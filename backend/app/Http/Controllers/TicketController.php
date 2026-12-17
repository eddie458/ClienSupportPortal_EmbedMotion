<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Services\PortalOptions;
use App\Services\ProjectAccess;
use App\Services\TicketActivity;
use App\Services\TicketEvidence;
use App\Services\TicketNotifications;
use App\Services\TicketView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicketController
{
    public function index(Request $request): array
    {
        $user = $request->user();
        $filters = $request->validate([
            'project' => 'integer', 'status' => Rule::in(PortalOptions::STATUSES),
            'q' => 'nullable|string|max:120', 'priority' => Rule::in(PortalOptions::PRIORITIES),
            'category' => 'integer', 'from' => 'date_format:Y-m-d', 'to' => 'date_format:Y-m-d',
            'page' => 'integer|min:1',
        ]);
        $tickets = Ticket::whereIn('project_id', ProjectAccess::query($user)->select('id'))->with('project');

        foreach (['project' => 'project_id', 'status' => 'status'] + ($user->isInternal() ? [
            'priority' => 'priority', 'category' => 'category_id',
        ] : []) as $filter => $column) {
            if (isset($filters[$filter])) {
                $tickets->where($column, $filters[$filter]);
            }
        }

        if (! empty($filters['q'])) {
            $search = '%'.$filters['q'].'%';
            $tickets->where(fn ($rows) => $rows->where('title', 'like', $search)->orWhere('ticket_number', 'like', $search));
        }

        foreach (['from' => '>=', 'to' => '<='] as $filter => $operator) {
            if ($user->isInternal() && isset($filters[$filter])) {
                $tickets->whereDate('created_at', $operator, $filters[$filter]);
            }
        }

        $result = $tickets->orderByDesc($user->isInternal() ? 'updated_at' : 'public_activity_at')
            ->orderByDesc('id')->paginate(15);

        return [
            'items' => $result->getCollection()->map(fn ($ticket) => TicketView::summary($ticket, $user)),
            'total' => $result->total(), 'page' => $result->currentPage(), 'last_page' => $result->lastPage(),
        ];
    }

    public function store(Request $request, TicketEvidence $evidence)
    {
        $user = $request->user();
        $reproductionUnknown = $request->boolean('reproduction_unknown');
        $reportRules = [
            'steps_to_reproduce' => [Rule::requiredIf(! $reproductionUnknown), Rule::prohibitedIf($reproductionUnknown), 'nullable', 'string', 'max:20000'],
            'reproduction_conditions' => [Rule::requiredIf($reproductionUnknown), 'nullable', 'string', 'max:3000'],
            'actual_result' => 'required|string|max:20000',
            'expected_result' => 'required|string|max:20000',
            'frequency' => ['nullable', Rule::in(['always', 'sometimes', 'once'])],
            'affected_area' => 'nullable|string|max:160',
            'affected_version' => 'nullable|string|max:160',
            'reported_environment' => 'nullable|string|max:500',
            'impact' => 'nullable|string|max:3000',
        ];
        $data = $request->validate([
            'project_id' => 'required|integer',
            'request_type' => ['sometimes', 'required', Rule::in(['problem'])],
            'title' => 'required|string|max:160',
            'description' => 'required|string|max:20000',
            'reproduction_unknown' => 'sometimes|required|boolean',
            'reporter_display_name' => 'nullable|string|max:100',
            'screen' => 'nullable|string|regex:/^\d{1,5}x\d{1,5}$/',
            'version_id' => 'nullable|integer', 'module_id' => 'nullable|integer',
        ] + $reportRules + TicketEvidence::rules());
        $report = array_filter(array_intersect_key($data, $reportRules), fn ($value) => $value !== null);

        $ticket = $evidence->transaction(function () use ($data, $user, $request, $evidence, $report) {
            $project = Project::lockForUpdate()->findOrFail($data['project_id']);
            abort_unless(ProjectAccess::canView($user, $project->id), 403);
            abort_unless($project->is_active, 422, __('portal.archived'));
            $sequence = $project->next_ticket_number;
            $project->increment('next_ticket_number');

            $ticket = Ticket::create([
                'project_id' => $project->id, 'sequence' => $sequence,
                'ticket_number' => $project->prefix.'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                'reporter_id' => $user->id, 'reporter_display_name' => $user->isShared() ? ($data['reporter_display_name'] ?? null) : null,
                'title' => $data['title'],
                'description' => $data['description'], 'request_type' => 'problem',
                'additional_details' => $report,
                'environment' => $this->environment($request, $data['screen'] ?? null),
                'status' => 'submitted', 'priority' => 'medium', 'public_activity_at' => now(),
            ] + $this->classification($project->id, $data));

            $evidence->save($ticket, $user, $data['files'] ?? [], 'public');
            TicketActivity::record($ticket, $user, 'created', true, to: 'submitted');
            TicketNotifications::publish($ticket, $user, 'created');

            return $ticket;
        });

        return response()->json(TicketView::details($ticket, $user), 201);
    }

    public function show(Request $request, Ticket $ticket): array
    {
        Gate::authorize('view', $ticket);

        return TicketView::details($ticket, $request->user());
    }

    public function update(Request $request, Ticket $ticket): array
    {
        Gate::authorize('update', $ticket);
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:160',
            'internal_description' => 'nullable|string|max:20000', 'resolution_notes' => 'nullable|string|max:20000',
            'target_date' => 'nullable|date_format:Y-m-d', 'category_id' => 'nullable|integer',
            'module_id' => 'nullable|integer', 'version_id' => 'nullable|integer',
            'related_ticket_id' => 'nullable|integer',
            'priority' => Rule::in(PortalOptions::PRIORITIES),
            'tags' => 'sometimes|array|max:12', 'tags.*' => 'required|string|max:50|distinct',
        ]);
        if (isset($data['priority'])) {
            Gate::authorize('prioritize', $ticket);
        }

        $data = $this->classification($ticket->project_id, $data) + $data;
        if (isset($data['related_ticket_id']) && ((int) $data['related_ticket_id'] === $ticket->id
            || ! Ticket::where('project_id', $ticket->project_id)->whereKey($data['related_ticket_id'])->exists())) {
            throw ValidationException::withMessages(['related_ticket_id' => __('portal.related_ticket')]);
        }

        DB::transaction(function () use ($ticket, $data, $request) {
            $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $tags = $data['tags'] ?? null;
            $changes = collect($data)->except('tags')->all();
            $locked->fill($changes);
            $changed = array_keys($locked->getDirty());
            $locked->save();

            if ($tags !== null && $tags !== $locked->tags()->orderBy('name')->pluck('name')->all()) {
                $locked->tags()->sync(collect($tags)->map(fn ($name) =>
                    Tag::firstOrCreate(['project_id' => $locked->project_id, 'name' => $name])->id)->all());
                $changed[] = 'tags';
            }
            if ($changed) {
                TicketActivity::record($locked, $request->user(), 'updated', in_array('title', $changed, true), details: ['fields' => $changed]);
            }
        });

        return $this->show($request, $ticket->fresh());
    }

    public function comments(Request $request, Ticket $ticket)
    {
        Gate::authorize('view', $ticket);

        return TicketView::comments($ticket, $request->user());
    }

    public function history(Request $request, Ticket $ticket)
    {
        Gate::authorize('view', $ticket);

        return TicketView::history($ticket, $request->user());
    }

    public function comment(Request $request, Ticket $ticket, TicketEvidence $evidence)
    {
        Gate::authorize('view', $ticket);
        $user = $request->user();
        $data = $request->validate([
            'body' => 'required|string|max:20000', 'visibility' => 'sometimes|in:public,internal',
            'reporter_display_name' => 'nullable|string|max:100',
        ] + TicketEvidence::rules());
        $visibility = $data['visibility'] ?? 'public';
        abort_if($visibility === 'internal' && ! $user->isInternal(), 403);

        $evidence->transaction(function () use ($ticket, $user, $data, $visibility, $evidence) {
            $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $id = DB::table('ticket_comments')->insertGetId([
                'ticket_id' => $locked->id, 'author_id' => $user->id, 'body' => $data['body'],
                'author_display_name' => $user->isShared() ? ($data['reporter_display_name'] ?? null) : null,
                'visibility' => $visibility, 'created_at' => now(),
            ]);
            $evidence->save($locked, $user, $data['files'] ?? [], $visibility, $id);
            $event = $visibility === 'public' ? 'public_reply' : 'internal_note';
            TicketActivity::record($locked, $user, $event, $visibility === 'public');
            TicketNotifications::publish($locked, $user, $event);
        });

        return response()->json($this->show($request, $ticket->fresh()), 201);
    }

    public function upload(Request $request, Ticket $ticket, TicketEvidence $evidence)
    {
        Gate::authorize('view', $ticket);
        $data = $request->validate([
            'visibility' => 'sometimes|in:public,internal',
        ] + TicketEvidence::rules());
        $user = $request->user();
        $visibility = $data['visibility'] ?? 'public';
        abort_if($visibility === 'internal' && ! $user->isInternal(), 403);
        if (empty($data['files'])) {
            throw ValidationException::withMessages(['files' => __('portal.upload_required')]);
        }

        $evidence->transaction(function () use ($ticket, $user, $data, $evidence, $visibility) {
            $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $evidence->save($locked, $user, $data['files'], $visibility);
            TicketActivity::record($locked, $user, 'evidence', $visibility === 'public');
            TicketNotifications::publish($locked, $user, $visibility === 'public' ? 'public_reply' : 'internal_note');
        });

        return response()->json($this->show($request, $ticket->fresh()), 201);
    }

    public function download(Request $request, int $id)
    {
        $file = DB::table('ticket_attachments')->where('id', $id)->first();
        abort_unless($file, 404);
        Gate::authorize('view', Ticket::findOrFail($file->ticket_id));
        abort_if($file->visibility === 'internal' && ! $request->user()->isInternal(), 404);
        abort_unless(TicketEvidence::disk()->exists($file->path), 404);

        return TicketEvidence::disk()->download($file->path, $file->original_name, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function status(Request $request, Ticket $ticket): array
    {
        Gate::authorize('view', $ticket);
        $data = $request->validate([
            'status' => ['required', Rule::in(PortalOptions::STATUSES)], 'explanation' => 'nullable|string|max:4000',
        ]);
        $user = $request->user();

        DB::transaction(function () use ($ticket, $user, $data) {
            $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $previous = $locked->status;
            $next = $data['status'];
            abort_unless($user->isInternal() || ($previous === 'resolved' && in_array($next, ['closed', 'reopened'], true)), 403);

            if ($previous === $next) {
                return;
            }

            $locked->update([
                'status' => $next, 'closed_at' => $next === 'closed' ? now() : null,
                'resolved_at' => match ($next) {
                    'resolved' => now(),
                    'closed' => $locked->resolved_at,
                    default => null,
                },
            ]);
            $event = in_array($next, ['awaiting_client', 'resolved', 'reopened', 'closed'], true) ? $next : 'status';
            TicketActivity::record($locked, $user, $event, true, $previous, $next, $data['explanation'] ?? null);
            TicketNotifications::publish($locked, $user, $event);
        });

        return $this->show($request, $ticket->fresh());
    }

    public function assign(Request $request, Ticket $ticket): array
    {
        Gate::authorize('assign', $ticket);
        $data = $request->validate(['user_id' => 'present|nullable|integer']);

        DB::transaction(function () use ($ticket, $data, $request) {
            Project::lockForUpdate()->findOrFail($ticket->project_id);
            Gate::authorize('assign', $ticket);
            $id = $data['user_id'] === null ? null : (int) $data['user_id'];
            if ($id !== null) {
                $developer = User::whereKey($id)->lockForUpdate()->first();
                if (! $developer?->is_active || ! $developer->isInternal() || $developer->internal_role !== 'developer'
                    || ! $ticket->project->members()->whereKey($id)->exists()) {
                    throw ValidationException::withMessages(['user_id' => __('portal.invalid_assignee')]);
                }
            }
            $locked = Ticket::lockForUpdate()->findOrFail($ticket->id);
            if ((int) $locked->assigned_to_user_id === (int) $id) {
                return;
            }

            $old = $locked->assigned_to_user_id;
            $locked->update(['assigned_to_user_id' => $id]);
            DB::table('ticket_assignments')->insert([
                'ticket_id' => $locked->id, 'assigned_to_user_id' => $id,
                'assigned_by_user_id' => $request->user()->id, 'created_at' => now(),
            ]);
            TicketActivity::record($locked, $request->user(), 'assignment', details: ['from' => $old, 'to' => $id]);
            TicketNotifications::publish($locked, $request->user(), 'assignment');
        });

        return $this->show($request, $ticket->fresh());
    }

    private function classification(int $project, array $data): array
    {
        $validated = [];
        foreach (['category_id' => 'ticket_categories', 'module_id' => 'project_modules', 'version_id' => 'project_versions'] as $field => $table) {
            if (isset($data[$field]) && ! DB::table($table)->where('project_id', $project)->where('id', $data[$field])->exists()) {
                throw ValidationException::withMessages([$field => __('portal.invalid_classification')]);
            }
            if (array_key_exists($field, $data)) {
                $validated[$field] = $data[$field];
            }
        }

        return $validated;
    }

    private function environment(Request $request, ?string $screen): array
    {
        $agent = Str::limit($request->userAgent() ?? '', 350, '');
        $platform = trim($request->header('Sec-CH-UA-Platform', ''), '"');
        $os = in_array($platform, ['Windows', 'macOS', 'Linux', 'Android', 'iOS', 'Chrome OS'], true)
            ? $platform
            : match (true) {
                str_contains($agent, 'Android') => 'Android',
                str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
                str_contains($agent, 'Windows') => 'Windows',
                str_contains($agent, 'Mac OS') => 'macOS',
                str_contains($agent, 'CrOS') => 'Chrome OS',
                str_contains($agent, 'Linux') => 'Linux',
                default => null,
            };

        return array_filter(['browser' => $agent, 'os' => $os, 'screen' => $screen]);
    }
}
