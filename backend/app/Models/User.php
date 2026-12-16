<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];
    protected $attributes = ['preferred_locale' => 'es', 'is_active' => false];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'password' => 'hashed'];
    }

    public function isInternal(): bool
    {
        return $this->account_type === 'internal';
    }

    public function isAdmin(): bool
    {
        return $this->isInternal() && $this->internal_role === 'administrator';
    }

    public function isShared(): bool
    {
        return $this->account_type === 'client' && $this->account_mode === 'shared';
    }

    public function projects()
    {
        return $this->belongsToMany(Project::class, 'project_members');
    }

    public function organizations()
    {
        return $this->belongsToMany(Organization::class, 'organization_members');
    }
}
