<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Sport;
use App\Models\Team;
use App\Models\TrainingSession;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * UC-02 View Dashboard (FR-40). Admin sees club-wide data, a Coach only their teams,
 * Staff only the modules they were given.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = Access::teamScope($user);
        $today = now()->toDateString();

        $teams = Team::where('is_active', true)->when($scope !== null, fn ($q) => $q->whereIn('id', $scope));
        $sports = Sport::where('is_active', true)
            ->when($scope !== null, fn ($q) => $q->whereHas('teams', fn ($t) => $t->whereIn('id', $scope)));

        $canPlayers = Access::canViewPlayers($user);
        $canMatches = Access::canViewMatches($user);

        $matchQuery = fn () => GameMatch::with(['team:id,name,category', 'sport:id,name'])
            ->whereIn('status', ['Scheduled', 'Postponed'])
            ->when($scope !== null, fn ($q) => $q->whereIn('team_id', $scope));

        $recent = AuditLog::with('user:id,name')->orderByDesc('id')->limit(8);
        if (! $user->isAdmin()) {
            $visiblePlayerIds = $canPlayers
                ? Player::when($scope !== null, fn ($q) => $q->whereIn('team_id', $scope))->pluck('id')
                : collect();
            $visibleMatchIds = $canMatches
                ? GameMatch::when($scope !== null, fn ($q) => $q->whereIn('team_id', $scope))->pluck('id')
                : collect();
            $visibleTrainingIds = Access::canViewTraining($user)
                ? TrainingSession::when($scope !== null, fn ($q) => $q->whereIn('team_id', $scope))->pluck('id')
                : collect();
            $recent->where(function ($q) use ($visiblePlayerIds, $visibleMatchIds, $visibleTrainingIds) {
                $q->where(fn ($p) => $p->where('auditable_type', 'player')->whereIn('auditable_id', $visiblePlayerIds))
                    ->orWhere(fn ($m) => $m->where('auditable_type', 'match')->whereIn('auditable_id', $visibleMatchIds))
                    ->orWhere(fn ($t) => $t->where('auditable_type', 'training')->whereIn('auditable_id', $visibleTrainingIds));
            });
        }

        return response()->json([
            'counts' => [
                'sports' => $sports->count(),
                'teams' => $teams->count(),
                'players' => $canPlayers
                    ? Player::where('is_archived', false)
                        ->when($scope !== null, fn ($q) => $q->whereIn('team_id', $scope))->count()
                    : null,
            ],
            'upcoming_matches' => $canMatches
                ? $matchQuery()->where('match_date', '>=', $today)
                    ->orderBy('match_date')->orderBy('match_time')->limit(5)->get()
                : [],
            // Matches whose date has passed but have no result yet (UC-11 work queue).
            'awaiting_result' => $canMatches
                ? $matchQuery()->where('match_date', '<', $today)
                    ->orderBy('match_date')->limit(5)->get()
                : [],
            // UC-08: next training sessions (null when the user has no access to training).
            'upcoming_training' => Access::canViewTraining($user)
                ? TrainingSession::with('team:id,name,category')
                    ->where('status', 'Scheduled')
                    ->where('session_date', '>=', $today)
                    ->when($scope !== null, fn ($q) => $q->whereIn('team_id', $scope))
                    ->orderBy('session_date')->orderBy('start_time')->limit(5)->get()
                : null,
            'recent_updates' => $recent->get(),
        ]);
    }
}
