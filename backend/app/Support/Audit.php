<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\SportIndicator;
use App\Models\StaffMember;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** NFR-21: records who changed what, and when. */
class Audit
{
    public static function log(?User $user, string $action, Model $model, string $summary, ?array $changes = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'auditable_type' => self::typeOf($model),
            'auditable_id' => $model->getKey(),
            'summary' => $summary,
            'changes' => $changes,
            'created_at' => now(),
        ]);
    }

    public static function typeOf(Model $model): string
    {
        return match (true) {
            $model instanceof Player => 'player',
            $model instanceof GameMatch => 'match',
            $model instanceof TrainingSession => 'training',
            $model instanceof SportIndicator => 'indicator',
            $model instanceof StaffMember => 'staff',
            default => strtolower(class_basename($model)),
        };
    }

    /** Old and new values of the attributes that are about to change. */
    public static function diff(Model $model): array
    {
        $changes = [];
        foreach ($model->getDirty() as $key => $new) {
            if (in_array($key, ['updated_at', 'updated_by'], true)) {
                continue;
            }
            $changes[$key] = ['from' => $model->getOriginal($key), 'to' => $new];
        }

        return $changes;
    }
}
