<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\PortalOptions;
use App\Services\ProjectAccess;
use App\Services\TicketView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupportController
{
    public function projects(Request $request)
    {
        $user = $request->user();
        return ProjectAccess::query($user)->with('organization:id,name')->orderBy('name')->get()->map(function ($project) use ($user) {
            $result = $project->only(['id', 'name', 'description', 'identifier', 'color', 'is_active']);
            if ($user->isInternal()) {
                $result += $project->only(['organization_id', 'organization', 'prefix', 'developer_priority']);
                $result['can_manage'] = ProjectAccess::canManage($user, $project->id);
                foreach (['categories' => 'ticket_categories', 'modules' => 'project_modules', 'versions' => 'project_versions'] as $key => $table) {
                    $result[$key] = DB::table($table)->where('project_id', $project->id)->orderBy('name')->get(['id', 'name']);
                }
            }
            return $result;
        });
    }

    public function dashboard(Request $request): array
    {
        $user = $request->user();
        abort_unless($user->isInternal(), 403);

        $projects = ProjectAccess::query($user);
        $tickets = Ticket::whereIn('project_id', (clone $projects)->select('id'));
        $counts = [
            'active' => (clone $tickets)->whereNotIn('status', PortalOptions::CLOSED)->count(),
            'new' => (clone $tickets)->where('status', 'submitted')->count(),
            'unassigned' => (clone $tickets)->whereNotIn('status', PortalOptions::CLOSED)->whereNull('assigned_to_user_id')->count(),
            'high' => (clone $tickets)->whereNotIn('status', PortalOptions::CLOSED)->whereIn('priority', ['high', 'critical'])->count(),
            'awaiting' => (clone $tickets)->where('status', 'awaiting_client')->count(),
            'progress' => (clone $tickets)->where('status', 'in_progress')->count(),
            'resolved' => (clone $tickets)->whereIn('status', ['resolved', 'closed'])->count(),
        ];

        return [
            'counts' => $counts,
            'projects' => $projects->orderBy('name')->addSelect(['tickets_count' =>
                Ticket::selectRaw('count(*)')->whereColumn('project_id', 'projects.id'),
            ])->get(['id', 'name', 'color', 'tickets_count'])->map(fn ($project) =>
                $project->only(['id', 'name', 'color', 'tickets_count'])),
            'recent' => $tickets->with('project')->orderByDesc('updated_at')->limit(8)->get()
                ->map(fn ($ticket) => TicketView::summary($ticket, $user)),
        ];
    }

    public function notifications(Request $request)
    {
        return $this->notificationQuery($request)->orderByDesc('n.id')->limit(40)
            ->get(['n.id', 'n.ticket_id', 'n.event', 'n.created_at', 'n.read_at', 't.ticket_number']);
    }

    public function read(Request $request, int $id)
    {
        $notice = $this->notificationQuery($request)->where('n.id', $id)->exists();
        abort_unless($notice, 404);
        DB::table('notifications')->where('id', $id)->where('user_id', $request->user()->id)
            ->update(['read_at' => now()]);

        return response()->noContent();
    }

    private function notificationQuery(Request $request)
    {
        $user = $request->user();

        return DB::table('notifications as n')->join('tickets as t', 't.id', '=', 'n.ticket_id')
            ->where('n.user_id', $user->id)
            ->whereIn('t.project_id', ProjectAccess::query($user)->select('id'))
            ->when(! $user->isInternal(), fn ($query) => $query->where('n.event', '!=', 'internal_note'));
    }
}
