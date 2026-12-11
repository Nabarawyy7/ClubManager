<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * FR-27: attendance percentage = sessions Present or Late / sessions held for that player.
 * A session counts as "held" for a player when it was not cancelled and attendance was
 * recorded for them in it.
 */
class AttendanceStats
{
    /** @return array<int, array{sessions_held:int, attended:int, percentage:float|null}> */
    public static function forPlayers(array $playerIds): array
    {
        $rows = DB::table('attendances')
            ->join('training_sessions', 'training_sessions.id', '=', 'attendances.training_session_id')
            ->where('training_sessions.status', '!=', 'Cancelled')
            ->whereIn('attendances.player_id', $playerIds)
            ->groupBy('attendances.player_id')
            ->select('attendances.player_id')
            ->selectRaw('COUNT(*) as held')
            ->selectRaw("SUM(CASE WHEN attendances.status IN ('Present', 'Late') THEN 1 ELSE 0 END) as attended")
            ->get()
            ->keyBy('player_id');

        $result = [];
        foreach ($playerIds as $id) {
            $row = $rows->get($id);
            $held = (int) ($row->held ?? 0);
            $attended = (int) ($row->attended ?? 0);
            $result[$id] = [
                'sessions_held' => $held,
                'attended' => $attended,
                'percentage' => $held > 0 ? round($attended * 100 / $held, 1) : null,
            ];
        }

        return $result;
    }

    public static function forPlayer(int $playerId): array
    {
        return self::forPlayers([$playerId])[$playerId];
    }
}
