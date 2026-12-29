<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['password', 'otp_failed_attempts', 'otp_locked_until'];

    protected $casts = [
        'password' => 'hashed',
        'status' => UserStatus::class,
        'email_verified_at' => 'datetime',
        'activated_at' => 'datetime',
        'two_factor_enabled' => 'boolean',
        'two_factor_enabled_at' => 'datetime',
        'otp_locked_until' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission->value, $this->role->permissions, true);
    }

    /** Vrai si ce compte détient au moins tous les droits du rôle donné. */
    public function covers(Role $role): bool
    {
        return array_diff($role->permissions, $this->role->permissions) === [];
    }

    public function needsTwoFactor(): bool
    {
        return $this->two_factor_enabled || $this->tenant->two_factor_required;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active && $this->email_verified_at !== null;
    }
}
