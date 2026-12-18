<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** UC-06 / FR-21: a coach or staff member's record, optionally linked to a user account. */
class StaffMember extends Model
{
    use HasFactory;

    protected $fillable = ['full_name', 'email', 'phone', 'role_title', 'specialty', 'user_id', 'is_active', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
