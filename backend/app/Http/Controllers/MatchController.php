<?php

namespace App\Http\Controllers;

use App\Models\GameMatch;
use App\Models\Player;
use App\Models\PlayerStatistic;
use App\Models\SportIndicator;
use App\Models\Team;
use App\Support\Access;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Match scheduling (FR-28, FR-29, FR-31) and UC-11 Record Match Result (FR-30, FR-32, FR-38).
 */
class MatchController extends Controller
{
    /** FR-31: list matches, filterable by sport, team, date range and status. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewMatches($user)) {
            Access::deny('You do not have permission to view matches.');
        }

        $filters = $request->validate([
            'sport_id' => ['nullable', 'integer'],
            'team_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(config('clubmanager.match_statuses'))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'The end date must be on or after the start date.',
        ]);

        $query = GameMatch::query()
            ->with(['sport:id,name', 'team:id,name,category'])
            ->orderBy('match_date')
            ->orderBy('match_time');

        foreach (['sport_id', 'team_id', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['from'])) {
            $query->where('match_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('match_date', '<=', $filters['to']);
        }

        // FR-31: a Coach only sees matches of their assigned teams.
        $scope = Access::teamScope($user);
        if ($scope !== null) {
            $query->whereIn('team_id', $scope);
        }

        return response()->json(['data' => $query->limit(500)->get()]);
    }

    public function show(Request $request, GameMatch $match): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewMatches($user) || ! Access::canSeeTeam($user, (int) $match->team_id)) {
            Access::deny('You do not have access to this match.');
        }

        $match->load(['sport:id,name', 'team:id,name,category', 'participants:players.id,players.full_name,players.player_code,players.availability_status', 'resultRecordedBy:id,name']);

        // UC-11 step 5: the team roster to pick participants from.
        $roster = Player::where('team_id', $match->team_id)
            ->where('is_archived', false)
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'player_code', 'position', 'availability_status']);

        return response()->json([
            'data' => $match,
            'roster' => $roster,
            'permissions' => [
                'can_schedule' => Access::canScheduleMatch($user, (int) $match->team_id),
                'can_record_result' => Access::canRecordResult($user, (int) $match->team_id),
                'can_record_statistics' => Access::canRecordStatistics($user, (int) $match->team_id),
                'can_view_statistics' => Access::canViewStatistics($user, (int) $match->team_id),
            ],
            'statistics_count' => $match->statistics()->count(),
            'result_blocked_reason' => $this->resultBlockedReason($match),
        ]);
    }

    /** FR-28: schedule a match. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validateSchedule($request);
        $team = Team::findOrFail($data['team_id']);

        if (! Access::canScheduleMatch($request->user(), (int) $team->id)) {
            Access::deny('You can only schedule matches for teams you have access to.');
        }
        if ((int) $team->sport_id !== (int) $data['sport_id']) {
            throw ValidationException::withMessages(['team_id' => ['The selected team does not belong to the selected sport.']]);
        }
        if (! $team->is_active) {
            throw ValidationException::withMessages(['team_id' => ["{$team->label()} is deactivated and can't be scheduled."]]);
        }
        $this->ensureNoClash($team, $data['match_date'], $data['match_time']);

        $match = DB::transaction(function () use ($data, $request) {
            $match = GameMatch::create($data + [
                'status' => 'Scheduled',
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            Audit::log($request->user(), 'created', $match, "Scheduled match vs {$match->opponent_name} on {$match->match_date}.");

            return $match;
        });

        return response()->json([
            'data' => $match->load(['sport:id,name', 'team:id,name,category']),
            'message' => "Match vs {$match->opponent_name} was scheduled.",
        ], 201);
    }

    /** FR-29: edit an open (Scheduled or Postponed) match. */
    public function update(Request $request, GameMatch $match): JsonResponse
    {
        $this->authorizeSchedule($request, $match);

        if (! $match->isOpen()) {
            return response()->json(['message' => "A {$match->status} match can't be edited here."], 422);
        }

        $data = $request->validate([
            'opponent_name' => ['required', 'string', 'max:150'],
            'match_date' => ['required', 'date_format:Y-m-d'],
            'match_time' => ['required', 'date_format:H:i'],
            'venue' => ['nullable', 'string', 'max:150'],
            'home_away' => ['required', Rule::in(['home', 'away'])],
        ], $this->scheduleMessages());

        $data['match_time'] .= ':00';
        $this->ensureNoClash($match->team, $data['match_date'], $data['match_time'], $match->id);

        DB::transaction(function () use ($match, $data, $request) {
            $match->fill($data);
            $changes = Audit::diff($match);
            $match->updated_by = $request->user()->id;
            $match->save();
            if ($changes !== []) {
                Audit::log($request->user(), 'updated', $match, 'Updated match details.', $changes);
            }
        });

        return response()->json(['data' => $match->fresh(), 'message' => 'Match details were updated.']);
    }

    /** FR-29: postponing requires a new date. */
    public function postpone(Request $request, GameMatch $match): JsonResponse
    {
        $this->authorizeSchedule($request, $match);

        if (! $match->isOpen()) {
            return response()->json(['message' => "A {$match->status} match can't be postponed."], 422);
        }

        $data = $request->validate([
            'match_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'match_time' => ['required', 'date_format:H:i'],
        ], [
            'match_date.required' => 'Postponing a match requires a new date.',
            'match_date.after_or_equal' => 'The new date cannot be in the past.',
            'match_time.required' => 'Enter the new kick-off time.',
        ]);

        $data['match_time'] .= ':00';
        if ($data['match_date'] === $match->match_date && $data['match_time'] === $this->normalTime($match->match_time)) {
            throw ValidationException::withMessages(['match_date' => ['Choose a date or time different from the current one.']]);
        }
        $this->ensureNoClash($match->team, $data['match_date'], $data['match_time'], $match->id);

        DB::transaction(function () use ($match, $data, $request) {
            $old = ['match_date' => $match->match_date, 'match_time' => $match->match_time];
            $match->fill($data + ['status' => 'Postponed', 'updated_by' => $request->user()->id])->save();
            Audit::log($request->user(), 'postponed', $match, "Postponed to {$data['match_date']}.", [
                'match_date' => ['from' => $old['match_date'], 'to' => $data['match_date']],
                'match_time' => ['from' => $old['match_time'], 'to' => $data['match_time']],
            ]);
        });

        return response()->json(['data' => $match->fresh(), 'message' => "Match postponed to {$data['match_date']}."]);
    }

    /** FR-29: completed matches cannot be cancelled. */
    public function cancel(Request $request, GameMatch $match): JsonResponse
    {
        $this->authorizeSchedule($request, $match);

        if ($match->status === 'Completed') {
            return response()->json(['message' => 'Completed matches cannot be cancelled.'], 422);
        }
        if ($match->status === 'Cancelled') {
            return response()->json(['message' => 'This match is already cancelled.'], 422);
        }

        DB::transaction(function () use ($match, $request) {
            $match->forceFill(['status' => 'Cancelled', 'updated_by' => $request->user()->id])->save();
            Audit::log($request->user(), 'cancelled', $match, "Cancelled match vs {$match->opponent_name}.");
        });

        return response()->json(['data' => $match->fresh(), 'message' => 'The match was cancelled.']);
    }

    /**
     * UC-11 Record Match Result (FR-30, FR-32, FR-38, NFR-13, NFR-21).
     * Also used to correct the result of a Completed match (UC-11 A2).
     */
    public function recordResult(Request $request, GameMatch $match): JsonResponse
    {
        if (! Access::canRecordResult($request->user(), (int) $match->team_id)) {
            Access::deny('Only a coach of this team or staff with the matches module can record results.');
        }

        // E1: blocked when the match is in the future or cancelled.
        if ($reason = $this->resultBlockedReason($match)) {
            return response()->json(['message' => $reason], 422);
        }

        // Step 7: UC-14 Validate Submitted Data.
        $data = $request->validate([
            'team_score' => ['required', 'integer', 'min:0', 'max:999'],
            'opponent_score' => ['required', 'integer', 'min:0', 'max:999'],
            'participants' => ['present', 'array'],
            'participants.*' => ['integer', 'distinct'],
            'confirm_unavailable' => ['sometimes', 'boolean'],
        ], [
            'team_score.required' => 'Enter your team\'s score.',
            'team_score.integer' => 'Scores must be whole numbers (0 or more).',
            'team_score.min' => 'Scores must be whole numbers (0 or more).',
            'opponent_score.required' => 'Enter the opponent\'s score.',
            'opponent_score.integer' => 'Scores must be whole numbers (0 or more).',
            'opponent_score.min' => 'Scores must be whole numbers (0 or more).',
            'participants.present' => 'Send the list of participating players (it can be empty).',
            'participants.*.distinct' => 'A player was selected more than once.',
        ]);

        $ids = array_map('intval', $data['participants']);
        $players = Player::whereIn('id', $ids)->get()->keyBy('id');

        // E3: every participant must be a registered (not archived) player of the match's team.
        $invalid = [];
        foreach ($ids as $id) {
            $p = $players->get($id);
            if ($p === null || (int) $p->team_id !== (int) $match->team_id || $p->is_archived) {
                $invalid[] = $p?->full_name ?? "player #{$id}";
            }
        }
        if ($invalid !== []) {
            throw ValidationException::withMessages(['participants' => [
                'Not registered in this match\'s team: '.implode(', ', $invalid).'.',
            ]]);
        }

        // A3 / FR-38: players who are not Available need an explicit confirmation.
        $unavailable = $players->reject(fn (Player $p) => $p->isAvailable());
        if ($unavailable->isNotEmpty() && ! ($data['confirm_unavailable'] ?? false)) {
            return response()->json([
                'message' => 'Some selected players are not Available. Confirm to include them, or remove them.',
                'errors' => ['participants' => ['Confirm the players who are not Available.']],
                'unavailable' => $unavailable->map(fn (Player $p) => [
                    'id' => $p->id, 'full_name' => $p->full_name, 'availability_status' => $p->availability_status,
                ])->values(),
            ], 422);
        }

        $wasCompleted = $match->status === 'Completed';
        $before = ['team_score' => $match->team_score, 'opponent_score' => $match->opponent_score];

        // Step 8: save result and participants together, or not at all (NFR-13).
        $statsRemoved = 0;
        DB::transaction(function () use ($match, $data, $ids, $players, $request, $wasCompleted, $before, &$statsRemoved) {
            $match->forceFill([
                'team_score' => (int) $data['team_score'],
                'opponent_score' => (int) $data['opponent_score'],
                'status' => 'Completed',
                'result_recorded_by' => $request->user()->id,
                'result_recorded_at' => now(),
                'updated_by' => $request->user()->id,
            ])->save();

            $sync = [];
            foreach ($ids as $id) {
                $sync[$id] = ['confirmed_unavailable' => ! $players[$id]->isAvailable()];
            }
            $match->participants()->sync($sync);

            // NFR-23: statistics of players no longer listed as participants are removed with the correction.
            $statsRemoved = PlayerStatistic::where('match_id', $match->id)->whereNotIn('player_id', $ids ?: [0])->delete();

            $score = "{$data['team_score']}-{$data['opponent_score']}";
            Audit::log(
                $request->user(),
                $wasCompleted ? 'result_updated' : 'result_recorded',
                $match,
                ($wasCompleted ? 'Corrected result to ' : 'Recorded result ').$score." vs {$match->opponent_name}, ".count($ids).' players.',
                [
                    'team_score' => ['from' => $before['team_score'], 'to' => (int) $data['team_score']],
                    'opponent_score' => ['from' => $before['opponent_score'], 'to' => (int) $data['opponent_score']],
                    'participants' => $ids,
                ] + ($statsRemoved ? ['statistics_removed' => $statsRemoved] : []),
            );
        });

        return response()->json([
            'data' => $match->fresh()->load(['participants:players.id,players.full_name,players.player_code,players.availability_status']),
            'message' => ($wasCompleted ? 'The result was updated.' : 'The result was saved and the match is now Completed.')
                .($statsRemoved ? " {$statsRemoved} statistic(s) of players no longer in the match were removed." : ''),
            // Step 9 / A1: offer Record statistics (UC-15) when the sport has active indicators.
            'next' => [
                'record_statistics_available' => $ids !== []
                    && SportIndicator::where('sport_id', $match->sport_id)->where('is_active', true)->exists(),
            ],
        ]);
    }

    private function resultBlockedReason(GameMatch $match): ?string
    {
        if ($match->status === 'Cancelled') {
            return 'This match was cancelled, so no result can be recorded.';
        }
        if (! $match->hasStarted()) {
            return "Results can only be entered on or after the match date ({$match->match_date}).";
        }

        return null;
    }

    private function validateSchedule(Request $request): array
    {
        $data = $request->validate([
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'opponent_name' => ['required', 'string', 'max:150'],
            'match_date' => ['required', 'date_format:Y-m-d'],
            'match_time' => ['required', 'date_format:H:i'],
            'venue' => ['nullable', 'string', 'max:150'],
            'home_away' => ['required', Rule::in(['home', 'away'])],
        ], $this->scheduleMessages());

        $data['match_time'] .= ':00';
        $data['opponent_name'] = trim($data['opponent_name']);

        return $data;
    }

    private function scheduleMessages(): array
    {
        return [
            'sport_id.required' => 'Choose a sport.',
            'team_id.required' => 'Choose a team.',
            'opponent_name.required' => 'Enter the opponent\'s name.',
            'match_date.required' => 'Enter the match date.',
            'match_date.date_format' => 'Enter the date as YYYY-MM-DD.',
            'match_time.required' => 'Enter the kick-off time.',
            'match_time.date_format' => 'Enter the time as HH:MM (24-hour).',
            'home_away.required' => 'Choose Home or Away.',
        ];
    }

    /** FR-28: a team cannot have two matches at the same date and time. */
    private function ensureNoClash(Team $team, string $date, string $time, ?int $ignoreId = null): void
    {
        $clash = GameMatch::where('team_id', $team->id)
            ->where('match_date', $date)
            ->whereIn('match_time', [$time, substr($time, 0, 5)])
            ->where('status', '!=', 'Cancelled')
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages(['match_time' => [
                "{$team->label()} already has a match vs {$clash->opponent_name} on {$date} at ".substr($time, 0, 5).'.',
            ]]);
        }
    }

    private function normalTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }

    private function authorizeSchedule(Request $request, GameMatch $match): void
    {
        if (! Access::canScheduleMatch($request->user(), (int) $match->team_id)) {
            Access::deny('You do not have permission to change this match.');
        }
    }
}
