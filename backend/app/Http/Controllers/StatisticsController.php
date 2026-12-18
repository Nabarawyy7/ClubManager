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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * UC-15 Record Player Statistics (FR-34, FR-35) and season totals (FR-36, NFR-23).
 *
 * A "season" is a calendar year of match dates (for example 2026 = 1 Jan to 31 Dec 2026).
 * Totals are always summed from the saved match entries, so they change as soon as an entry changes.
 */
class StatisticsController extends Controller
{
    /** FR-34: the entry form for one match: its participants x its sport's indicators. */
    public function showMatch(Request $request, GameMatch $match): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewStatistics($user, (int) $match->team_id) || ! Access::canSeeTeam($user, (int) $match->team_id)) {
            Access::deny('You do not have access to this match\'s statistics.');
        }

        return response()->json($this->matchPayload($request, $match));
    }

    /** FR-34 / FR-35: save new values and edits in one transaction (NFR-13). A blank value removes an entry. */
    public function saveMatch(Request $request, GameMatch $match): JsonResponse
    {
        $user = $request->user();
        if (! Access::canRecordStatistics($user, (int) $match->team_id)) {
            Access::deny('Only the team\'s coach or staff with the matches module can record statistics.');
        }
        if ($match->status !== 'Completed') {
            return response()->json(['message' => 'Statistics can only be recorded for a completed match. Record the result first.'], 422);
        }

        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:2000'],
            'entries.*.player_id' => ['required', 'integer'],
            'entries.*.indicator_id' => ['required', 'integer'],
            'entries.*.value' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'entries.required' => 'There are no statistics to save.',
            'entries.*.value.integer' => 'Each value must be a whole number.',
            'entries.*.value.min' => 'Values cannot be negative.',
            'entries.*.value.max' => 'Values must be 9999 or less.',
        ]);

        $participants = $match->participants()->pluck('players.full_name', 'players.id');
        $indicators = SportIndicator::whereIn('id', collect($data['entries'])->pluck('indicator_id')->unique())->get()->keyBy('id');
        $existing = PlayerStatistic::where('match_id', $match->id)->get()
            ->keyBy(fn ($s) => $s->player_id.'-'.$s->sport_indicator_id);

        $errors = [];
        $seen = [];
        foreach ($data['entries'] as $i => $entry) {
            $key = $entry['player_id'].'-'.$entry['indicator_id'];
            $indicator = $indicators->get($entry['indicator_id']);

            if (! $participants->has($entry['player_id'])) {
                $errors["entries.$i.player_id"] = ['This player did not take part in the match. Add them to the result first.'];
            } elseif (! $indicator) {
                $errors["entries.$i.indicator_id"] = ['This indicator does not exist.'];
            } elseif ((int) $indicator->sport_id !== (int) $match->sport_id) {
                // FR-34: indicators from another sport are rejected.
                $errors["entries.$i.indicator_id"] = ["\"{$indicator->name}\" belongs to another sport and can't be used for this match."];
            } elseif (! $indicator->is_active && ! $existing->has($key)) {
                $errors["entries.$i.indicator_id"] = ["\"{$indicator->name}\" is deactivated, so no new values can be entered for it."];
            } elseif (isset($seen[$key])) {
                $errors["entries.$i.value"] = ['The same player and indicator appear twice.'];
            }
            $seen[$key] = true;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $changes = [];
        DB::transaction(function () use ($data, $match, $user, $existing, $participants, $indicators, &$changes) {
            foreach ($data['entries'] as $entry) {
                $key = $entry['player_id'].'-'.$entry['indicator_id'];
                $old = $existing->get($key);
                $value = $entry['value'];
                $label = $participants[$entry['player_id']].' / '.$indicators[$entry['indicator_id']]->name;

                if ($value === null || $value === '') {
                    if ($old) {
                        $changes[$label] = ['from' => $old->value, 'to' => null];
                        $old->delete();
                    }

                    continue;
                }
                if ($old) {
                    if ($old->value !== (int) $value) {
                        $changes[$label] = ['from' => $old->value, 'to' => (int) $value];
                        $old->update(['value' => (int) $value, 'updated_by' => $user->id]);
                    }

                    continue;
                }
                PlayerStatistic::create([
                    'match_id' => $match->id,
                    'player_id' => $entry['player_id'],
                    'sport_indicator_id' => $entry['indicator_id'],
                    'value' => (int) $value,
                    'recorded_by' => $user->id,
                    'updated_by' => $user->id,
                ]);
                $changes[$label] = ['from' => null, 'to' => (int) $value];
            }

            if ($changes) {
                // NFR-21: who changed which statistics, and when.
                Audit::log($user, 'statistics', $match, 'Saved '.count($changes)." statistic(s) for the match vs {$match->opponent_name}.", $changes);
            }
        });

        $payload = $this->matchPayload($request, $match->fresh());
        $payload['message'] = $changes
            ? 'Statistics saved: '.count($changes).' value(s) changed. Season totals are updated.'
            : 'Nothing changed.';

        return response()->json($payload);
    }

    /** FR-36: a player's season totals and the match entries they are summed from. */
    public function player(Request $request, Player $player): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewStatistics($user, (int) $player->team_id)) {
            Access::deny('You do not have access to this player\'s statistics.');
        }

        $base = PlayerStatistic::query()
            ->join('matches', 'matches.id', '=', 'player_statistics.match_id')
            ->where('player_statistics.player_id', $player->id);

        $seasons = $this->seasonsFor(clone $base);
        $season = $this->pickSeason($request, $seasons);
        [$from, $to] = $this->seasonRange($season);

        $entries = (clone $base)
            ->whereBetween('matches.match_date', [$from, $to])
            ->get(['player_statistics.sport_indicator_id', 'player_statistics.value', 'matches.id as match_id', 'matches.match_date', 'matches.opponent_name']);

        $indicators = $this->indicatorsFor((int) $player->sport_id, $entries->pluck('sport_indicator_id')->unique()->all());

        $matches = $entries->groupBy('match_id')->map(function (Collection $rows) {
            $first = $rows->first();

            return [
                'match_id' => (int) $first->match_id,
                'match_date' => $first->match_date,
                'opponent_name' => $first->opponent_name,
                'values' => $rows->mapWithKeys(fn ($r) => [(int) $r->sport_indicator_id => (int) $r->value]),
            ];
        })->sortBy('match_date')->values();

        $totals = $indicators->map(fn ($ind) => [
            'indicator_id' => $ind->id,
            'name' => $ind->name,
            'total' => (int) $entries->where('sport_indicator_id', $ind->id)->sum('value'),
        ])->values();

        return response()->json([
            'season' => $season,
            'seasons' => $seasons,
            'indicators' => $indicators->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'is_active' => $i->is_active])->values(),
            'totals' => $totals,
            'matches' => $matches,
            'appearances' => $matches->count(),
        ]);
    }

    /** FR-36: season totals per player of a team, plus the team total (NFR-23: equal to the sum of entries). */
    public function team(Request $request, Team $team): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewStatistics($user, (int) $team->id) || ! Access::canSeeTeam($user, (int) $team->id)) {
            Access::deny('You do not have access to this team\'s statistics.');
        }

        $base = PlayerStatistic::query()
            ->join('matches', 'matches.id', '=', 'player_statistics.match_id')
            ->where('matches.team_id', $team->id);

        $seasons = $this->seasonsFor(clone $base);
        $season = $this->pickSeason($request, $seasons);
        [$from, $to] = $this->seasonRange($season);

        $entries = (clone $base)
            ->whereBetween('matches.match_date', [$from, $to])
            ->get(['player_statistics.player_id', 'player_statistics.sport_indicator_id', 'player_statistics.value', 'player_statistics.match_id']);

        $indicators = $this->indicatorsFor((int) $team->sport_id, $entries->pluck('sport_indicator_id')->unique()->all());
        $names = Player::whereIn('id', $entries->pluck('player_id')->unique())->get(['id', 'full_name', 'player_code'])->keyBy('id');

        $rows = $entries->groupBy('player_id')->map(function (Collection $rows, $playerId) use ($indicators, $names) {
            return [
                'player_id' => (int) $playerId,
                'full_name' => $names[$playerId]->full_name ?? 'Unknown player',
                'player_code' => $names[$playerId]->player_code ?? '',
                'appearances' => $rows->pluck('match_id')->unique()->count(),
                'totals' => $indicators->mapWithKeys(fn ($ind) => [$ind->id => (int) $rows->where('sport_indicator_id', $ind->id)->sum('value')]),
            ];
        })->sortBy('full_name')->values();

        return response()->json([
            'team' => ['id' => $team->id, 'name' => $team->name, 'category' => $team->category, 'sport_id' => $team->sport_id],
            'season' => $season,
            'seasons' => $seasons,
            'indicators' => $indicators->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'is_active' => $i->is_active])->values(),
            'players' => $rows,
            'team_totals' => $indicators->mapWithKeys(fn ($ind) => [$ind->id => (int) $entries->where('sport_indicator_id', $ind->id)->sum('value')]),
            'matches_with_statistics' => $entries->pluck('match_id')->unique()->count(),
        ]);
    }

    private function matchPayload(Request $request, GameMatch $match): array
    {
        $user = $request->user();
        $match->loadMissing(['sport:id,name', 'team:id,name,category']);
        $participants = $match->participants()->orderBy('full_name')->get(['players.id', 'players.full_name', 'players.player_code', 'players.position']);
        $stats = PlayerStatistic::with('updatedBy:id,name')->where('match_id', $match->id)->get();

        // Active indicators of the match's sport, plus any deactivated ones already used in this match.
        $indicators = $this->indicatorsFor((int) $match->sport_id, $stats->pluck('sport_indicator_id')->unique()->all());

        $values = [];
        foreach ($stats as $s) {
            $values[$s->player_id][$s->sport_indicator_id] = $s->value;
        }
        $last = $stats->sortByDesc('updated_at')->first();

        $blocked = null;
        if ($match->status !== 'Completed') {
            $blocked = 'Statistics can be recorded once the match result has been saved.';
        } elseif ($participants->isEmpty()) {
            $blocked = 'No players were recorded as taking part in this match.';
        } elseif ($indicators->where('is_active', true)->isEmpty()) {
            $blocked = "No active indicators are defined for {$match->sport->name}. Ask the administrator to add them (Indicators page).";
        }

        return [
            'match' => [
                'id' => $match->id,
                'opponent_name' => $match->opponent_name,
                'match_date' => $match->match_date,
                'status' => $match->status,
                'team_score' => $match->team_score,
                'opponent_score' => $match->opponent_score,
                'sport' => $match->sport,
                'team' => $match->team,
            ],
            'indicators' => $indicators->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'description' => $i->description, 'is_active' => $i->is_active])->values(),
            'players' => $participants->map(fn ($p) => ['id' => $p->id, 'full_name' => $p->full_name, 'player_code' => $p->player_code, 'position' => $p->position])->values(),
            'values' => (object) $values,
            'last_updated' => $last ? ['at' => $last->updated_at, 'by' => $last->updatedBy?->name] : null,
            'can_edit' => $blocked === null && Access::canRecordStatistics($user, (int) $match->team_id),
            'blocked_reason' => $blocked,
        ];
    }

    private function indicatorsFor(int $sportId, array $usedIds = []): Collection
    {
        return SportIndicator::where('sport_id', $sportId)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $usedIds ?: [0]))
            ->orderBy('sort_order')->orderBy('name')
            ->get();
    }

    /** Years (seasons) that have statistics, newest first. */
    private function seasonsFor($query): array
    {
        return $query->toBase()
            ->selectRaw('SUBSTR(matches.match_date, 1, 4) as season')
            ->distinct()
            ->get()
            ->pluck('season')->map(fn ($s) => (int) $s)->sortDesc()->values()->all();
    }

    private function pickSeason(Request $request, array $seasons): int
    {
        $request->validate(['season' => ['nullable', 'integer', 'min:2000', 'max:2100']], [
            'season.integer' => 'The season must be a year, for example 2026.',
        ]);

        return (int) ($request->input('season') ?: ($seasons[0] ?? now()->year));
    }

    private function seasonRange(int $season): array
    {
        return ["$season-01-01", "$season-12-31"];
    }
}
