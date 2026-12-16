<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ProjectAccess
{
    public static function query(User $user): Builder
    {
        $projects = Project::query();

        if (! $user->isAdmin()) {
            $projects->whereHas('members', fn ($members) => $members->whereKey($user->id));
        }

        if (! $user->isInternal()) {
            $projects->whereIn('organization_id', $user->organizations()->select('organizations.id'));
        }

        return $projects;
    }

    public static function canView(User $user, int $projectId): bool
    {
        return self::query($user)->whereKey($projectId)->exists();
    }

    public static function canManage(User $user, int $projectId): bool
    {
        return ($user->isAdmin() || $user->internal_role === 'project_manager')
            && self::canView($user, $projectId);
    }
}
