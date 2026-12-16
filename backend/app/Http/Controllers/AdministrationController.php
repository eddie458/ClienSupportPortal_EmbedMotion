<?php

namespace App\Http\Controllers;

use App\Jobs\SendPortalMail;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit;
use App\Services\PortalOptions;
use App\Services\ProjectAccess;
use App\Services\TicketActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdministrationController
{
    private const CONFIG_LISTS = ['modules' => 'project_modules', 'versions' => 'project_versions', 'categories' => 'ticket_categories'];

    public function organizations(Request $request)
    {
        $this->admin($request);

        return Organization::orderBy('name')->get();
    }

    public function organization(Request $request, ?Organization $organization = null)
    {
        $admin = $this->admin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('organizations')->ignore($organization?->id)],
            'description' => 'nullable|string|max:5000',
        ]);
        $saved = DB::transaction(function () use ($organization, $data, $admin) {
            $model = $organization ?? new Organization;
            $model->fill($data)->save();
            Audit::record($admin->id, 'organization_saved', ['organization_id' => $model->id]);

            return $model;
        });

        return response()->json($saved, $organization ? 200 : 201);
    }

    public function project(Request $request, ?Project $project = null)
    {
        $actor = $request->user();
        if ($project) {
            abort_unless(ProjectAccess::canManage($actor, $project->id), 403);
        } else {
            $this->admin($request);
        }

        $rules = [
            'name' => 'required|string|max:150', 'description' => 'nullable|string|max:5000',
            'is_active' => 'required|boolean', 'developer_priority' => 'required|boolean',
            'color' => 'required|in:blue,teal,purple,amber',
        ];
        if (! $project) {
            $rules += [
                'identifier' => ['required', 'alpha_dash:ascii', 'max:70', Rule::unique('projects')],
                'prefix' => ['required', 'regex:/^[A-Z][A-Z0-9]{1,11}$/', Rule::unique('projects')],
                'organization_id' => 'required|integer|exists:organizations,id',
            ];
        }
        foreach (self::CONFIG_LISTS as $key => $table) {
            $rules[$key] = 'sometimes|array|max:60';
            $rules[$key.'.*'] = 'required|string|max:100|distinct:ignore_case';
        }

        $data = $request->validate($rules);
        $saved = DB::transaction(function () use ($project, $data, $actor) {
            $model = $project ? Project::lockForUpdate()->findOrFail($project->id) : new Project;
            $model->fill(collect($data)->except(array_keys(self::CONFIG_LISTS))->all())->save();
            foreach (self::CONFIG_LISTS as $key => $table) {
                if (! array_key_exists($key, $data)) {
                    continue;
                }
                DB::table($table)->where('project_id', $model->id)->whereNotIn('name', $data[$key])->delete();
                foreach ($data[$key] as $name) {
                    DB::table($table)->insertOrIgnore(['project_id' => $model->id, 'name' => $name]);
                }
            }
            Audit::record($actor->id, 'project_saved', ['project_id' => $model->id]);

            return $model;
        });

        return response()->json($saved->only(['id', 'name', 'identifier']), $project ? 200 : 201);
    }

    public function members(Request $request, Project $project)
    {
        abort_unless(ProjectAccess::canManage($request->user(), $project->id), 403);

        return $project->members()->orderBy('name')->get([
            'users.id', 'name', 'username', 'account_type', 'account_mode', 'internal_role', 'is_active',
        ]);
    }

    public function membership(Request $request, Project $project, string $user)
    {
        $actor = $request->user();
        abort_unless(ProjectAccess::canManage($actor, $project->id), 403);
        $data = $request->validate(['member' => 'required|boolean']);
        DB::transaction(function () use ($actor, $project, $user, $data) {
            Project::lockForUpdate()->findOrFail($project->id);
            abort_unless(ProjectAccess::canManage($actor, $project->id), 403);
            $account = User::where('username', strtolower($user))->lockForUpdate()->first();
            if (! $account || $account->isAdmin()
                || ($account->isInternal() && ! $actor->isAdmin() && $account->internal_role !== 'developer')
                || (! $account->isInternal() && ! $account->organizations()->whereKey($project->organization_id)->exists())) {
                throw ValidationException::withMessages(['username' => __('portal.invalid_member')]);
            }

            if ($account->isShared()) {
                abort_if(! $data['member'] || $account->projects()->where('projects.id', '!=', $project->id)->exists(),
                    422, __('portal.shared_project'));
            }
            if ($data['member']) {
                $project->members()->syncWithoutDetaching([$account->id]);
            } else {
                $project->members()->detach($account->id);
                $this->clearAssignments($actor, $account->id, $project->id);
            }
            Audit::record($actor->id, 'membership_changed', [
                'project_id' => $project->id, 'user_id' => $account->id, 'member' => $data['member'],
            ]);
        });

        return response()->noContent();
    }

    public function users(Request $request)
    {
        $this->admin($request);

        return User::with(['projects:id,name', 'organizations:id,name'])->orderBy('name')->get()
            ->map(fn (User $user) => $user->only([
                'id', 'name', 'email', 'username', 'account_type', 'account_mode', 'internal_role',
                'is_active', 'preferred_locale', 'projects', 'organizations',
            ]) + ['pending' => DB::table('user_invitations')->where('user_id', $user->id)->exists()]);
    }

    public function invite(Request $request)
    {
        $admin = $this->admin($request);
        $request->merge([
            'email' => is_string($request->input('email')) ? strtolower($request->input('email')) : $request->input('email'),
            'username' => is_string($request->input('username')) ? strtolower($request->input('username')) : $request->input('username'),
        ]);
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:190|unique:users',
            'username' => 'required|alpha_dash:ascii|max:80|unique:users',
            'account_type' => 'required|in:client,internal',
            'account_mode' => 'exclude_unless:account_type,client|required|in:individual,shared',
            'internal_role' => 'exclude_unless:account_type,internal|required|in:administrator,project_manager,developer',
            'preferred_locale' => 'required|in:es,en',
            'organization_ids' => 'sometimes|array|max:100',
            'organization_ids.*' => 'required|integer|distinct|exists:organizations,id',
            'project_ids' => 'sometimes|array|max:100',
            'project_ids.*' => 'required|integer|distinct|exists:projects,id',
        ]);

        $user = DB::transaction(function () use ($data, $admin) {
            $projectIds = $data['project_ids'] ?? [];
            $projects = Project::whereIn('id', $projectIds)->orderBy('id')->lockForUpdate()->get();
            $organizations = collect($data['organization_ids'] ?? [])->merge($projects->pluck('organization_id'))->unique();
            if (($data['account_mode'] ?? null) === 'shared' && $projects->count() !== 1) {
                throw ValidationException::withMessages(['project_ids' => __('portal.shared_project')]);
            }
            $account = User::create(collect($data)->except(['project_ids', 'organization_ids'])->all()
                + ['password' => Str::random(48), 'is_active' => false]);
            $account->projects()->sync($projects->modelKeys());
            $account->organizations()->sync($organizations->all());
            $this->generateInvitation($account, $admin);
            return $account;
        });

        return response()->json(['id' => $user->id], 201);
    }

    public function reinvite(Request $request, User $user)
    {
        $admin = $this->admin($request);
        DB::transaction(function () use ($user, $admin) {
            $account = User::lockForUpdate()->findOrFail($user->id);
            abort_if($account->is_active || ! DB::table('user_invitations')->where('user_id', $user->id)->exists(), 422, __('portal.invalid_link'));
            $this->generateInvitation($account, $admin);
        });

        return response()->noContent();
    }

    public function user(Request $request, User $user)
    {
        $admin = $this->admin($request);
        foreach (['email', 'username'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => strtolower($request->input($field))]);
            }
        }
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'email' => ['sometimes', 'required', 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'username' => ['sometimes', 'required', 'alpha_dash:ascii', 'max:80', Rule::unique('users')->ignore($user->id)],
            'preferred_locale' => 'sometimes|required|in:es,en',
            'is_active' => 'sometimes|required|boolean',
            'internal_role' => 'sometimes|required|in:administrator,project_manager,developer',
            'organization_ids' => 'sometimes|array|max:100',
            'organization_ids.*' => 'required|integer|distinct|exists:organizations,id',
        ]);

        DB::transaction(function () use ($user, $data, $admin) {
            $accounts = User::whereIn('id', [$admin->id, $user->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $accounts[$admin->id];
            $account = $accounts[$user->id];
            abort_unless($actor->is_active && $actor->isAdmin(), 403);
            abort_if($account->id === $actor->id && (
                (isset($data['is_active']) && ! $data['is_active'])
                || (isset($data['internal_role']) && $data['internal_role'] !== 'administrator')
            ), 422, __('portal.admin_disable'));
            abort_if(! $account->isInternal() && isset($data['internal_role']), 422, __('portal.invalid_member'));
            $pending = DB::table('user_invitations')->where('user_id', $user->id)->exists();
            if (($data['is_active'] ?? false) && $pending) {
                abort(422, __('portal.pending'));
            }
            if (array_key_exists('organization_ids', $data)) {
                $organizations = $account->projects()->pluck('organization_id')->merge($data['organization_ids'])->unique();
                $account->organizations()->sync($organizations->all());
            }
            $oldEmail = $account->email;
            $account->update(collect($data)->except('organization_ids')->all());
            if ($account->wasChanged('email')) {
                DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
                if ($pending) {
                    $this->generateInvitation($account, $actor);
                }
            }
            if (! $account->is_active || $account->wasChanged('internal_role')) {
                DB::table('sessions')->where('user_id', $account->id)->delete();
            }
            if (! $account->is_active || ($account->wasChanged('internal_role') && $account->internal_role !== 'developer')) {
                $this->clearAssignments($admin, $account->id);
            }
            Audit::record($admin->id, 'user_saved', ['user_id' => $account->id, 'fields' => array_keys($data)]);
        });

        return response()->noContent();
    }

    public function settings(Request $request): array
    {
        $this->admin($request);

        return PortalOptions::uploads();
    }

    public function saveSettings(Request $request): array
    {
        $admin = $this->admin($request);
        $data = $request->validate(['max_files' => 'required|integer|min:1|max:20', 'max_kb' => 'required|integer|min:1|max:51200']);
        DB::transaction(function () use ($data, $admin) {
            foreach ($data as $key => $value) {
                DB::table('settings')->upsert([['key' => 'upload_'.$key, 'value' => (string) $value]], ['key'], ['value']);
            }
            Audit::record($admin->id, 'settings_saved', $data);
        });

        return PortalOptions::uploads();
    }

    private function admin(Request $request): User
    {
        abort_unless($request->user()->isAdmin(), 403);

        return $request->user();
    }

    private function generateInvitation(User $user, User $admin): void
    {
        $token = Str::random(64);
        DB::table('user_invitations')->updateOrInsert(['user_id' => $user->id], [
            'token' => hash('sha256', $token), 'expires_at' => now()->addDays(3),
        ]);
        Audit::record($admin->id, 'user_invited', ['user_id' => $user->id]);
        SendPortalMail::dispatch($user->id, 'invited', actionPath: '/invite?token='.$token);
    }

    private function clearAssignments(User $actor, int $userId, ?int $projectId = null): void
    {
        $tickets = Ticket::where('assigned_to_user_id', $userId)
            ->when($projectId, fn ($rows) => $rows->where('project_id', $projectId))
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($tickets as $ticket) {
            $ticket->update(['assigned_to_user_id' => null]);
            DB::table('ticket_assignments')->insert([
                'ticket_id' => $ticket->id, 'assigned_by_user_id' => $actor->id, 'created_at' => now(),
            ]);
            TicketActivity::record($ticket, $actor, 'assignment', details: ['from' => $userId, 'to' => null]);
        }
    }
}
