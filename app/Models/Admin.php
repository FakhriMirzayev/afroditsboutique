<?php

namespace App\Models;

use App\Enums\AdminRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Admin extends Authenticatable
{
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    // Same defaults as the database columns, so a freshly created model
    // already knows its role and status before it is reloaded.
    protected $attributes = [
        'role' => 'receptionist',
        'is_active' => true,
    ];

    protected $casts = [
        'role' => AdminRole::class,
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
    ];

    public function isOwner(): bool
    {
        return $this->role === AdminRole::Owner;
    }

    /**
     * Whether this admin's role grants the permission (config/permissions.php).
     * Inactive admins have no permissions at all.
     */
    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active || ! $this->role instanceof AdminRole) {
            return false;
        }

        $granted = config('permissions.roles.' . $this->role->value, []);

        return in_array('*', $granted, true) || in_array($permission, $granted, true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
