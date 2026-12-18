<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** UC-15 / FR-34: one player's value for one indicator in one completed match. */
class PlayerStatistic extends Model
{
    protected $fillable = ['match_id', 'player_id', 'sport_indicator_id', 'value', 'recorded_by', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(GameMatch::class, 'match_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(SportIndicator::class, 'sport_indicator_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
