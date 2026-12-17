<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FR-07: the club's general information. The system manages one club. */
class Club extends Model
{
    protected $fillable = ['name', 'address', 'phone', 'email', 'website', 'founded_year', 'updated_by'];

    protected function casts(): array
    {
        return ['founded_year' => 'integer'];
    }

    /** The club record, created with a placeholder name the first time it is needed. */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first()
            ?? static::create(['name' => config('clubmanager.default_club_name')]);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
