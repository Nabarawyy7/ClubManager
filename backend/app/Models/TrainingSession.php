<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'team_id', 'session_date', 'start_time', 'end_time', 'location', 'status',
        'created_by', 'updated_by',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function isCancelled(): bool
    {
        return $this->status === 'Cancelled';
    }

    /** FR-25: attendance cannot be recorded for a future session. */
    public function hasStarted(): bool
    {
        return $this->session_date <= now()->toDateString();
    }
}
