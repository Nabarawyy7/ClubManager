<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A match. Named GameMatch because "match" is a reserved word in PHP 8.
 */
class GameMatch extends Model
{
    use HasFactory;

    protected $table = 'matches';

    protected $fillable = [
        'sport_id', 'team_id', 'opponent_name', 'match_date', 'match_time', 'venue',
        'home_away', 'status', 'team_score', 'opponent_score',
        'result_recorded_by', 'result_recorded_at', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'team_score' => 'integer',
            'opponent_score' => 'integer',
            'result_recorded_at' => 'datetime',
        ];
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'match_player', 'match_id', 'player_id')
            ->withPivot('confirmed_unavailable')
            ->withTimestamps();
    }

    public function resultRecordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_recorded_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['Scheduled', 'Postponed'], true);
    }

    /** UC-11 E1: a result can only be entered on or after the match date. */
    public function hasStarted(): bool
    {
        return $this->match_date <= now()->toDateString();
    }

    /** UC-15: statistics recorded for this match. */
    public function statistics(): HasMany
    {
        return $this->hasMany(PlayerStatistic::class, 'match_id');
    }
}
