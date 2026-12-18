<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'modules', 'is_active',
    ];

    protected $hidden = [
        'password', 'remember_token', 'failed_login_attempts', 'locked_until',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed', // NFR-16: stored as a bcrypt hash
            'modules' => 'array',
            'is_active' => 'boolean',
            'locked_until' => 'datetime',
            'failed_login_attempts' => 'integer',
        ];
    }

    /** Teams this user coaches (FR-13). */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'coach_team')->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isCoach(): bool
    {
        return $this->role === 'coach';
    }

    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }

    /** FR-04: Staff only use the modules the Admin gave them. */
    public function hasModule(string $module): bool
    {
        return in_array($module, $this->modules ?? [], true);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** UC-06: the coach or staff record linked to this account, if any. */
    public function staffMember(): HasOne
    {
        return $this->hasOne(StaffMember::class);
    }
}
