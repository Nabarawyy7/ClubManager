<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Models\Sport;
use App\Models\SportIndicator;
use App\Models\Team;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * UC-13 Generate Performance Report (FR-41, FR-42).
 *
 * Reports on players, teams, attendance, matches and performance, filterable by sport, team,
 * player and date range. The response holds the table (columns + rows) and the chart settings;
 * the chart is drawn from the same rows, so both always show the same figures (FR-42).
 * Coaches only get data for their own teams (FR-06). Totals are computed with SQL aggregates
 * so large data sets stay fast (NFR-03).
 */
class ReportController extends Controller
{
    private const TYPES = ['players', 'teams', 'attendance', 'matches', 'performance'];

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewReports($user)) {
            Access::deny('Only the administrator and coaches can generate reports.');
        }

        $f = $request->validate([
            'type' => ['required', Rule::in(self::TYPES)],
            'sport_id' => ['nullable', 'integer', 'exists:sports,id'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'player_id' => ['nullable', 'integer', 'exists:players,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'type.required' => 'Choose a report.',
            'type.in' => 'Choose one of: players, teams, attendance, matches, performance.',
            'sport_id.exists' => 'The selected sport does not exist.',
            'team_id.exists' => 'The selected team does not exist.',
            'player_id.exists' => 'The selected player does not exist.',
            'from.date_format' => 'Enter the start date as YYYY-MM-DD.',
            'to.date_format' => 'Enter the end date as YYYY-MM-DD.',
            'to.after_or_equal' => 'The end date must be on or after the start date.',
        ]);

        $sport = ! empty($f['sport_id']) ? Sport::find($f['sport_id']) : null;
        $team = ! empty($f['team_id']) ? Team::find($f['team_id']) : null;
        $player = ! empty($f['player_id']) ? Player::with('team:id,name,category')->find($f['player_id']) : null;

        // FR-41: an invalid filter combination returns a validation message.
        if ($team && $sport && (int) $team->sport_id !== (int) $sport->id) {
            throw ValidationException::withMessages(['team_id' => ["{$team->label()} is not a {$sport->name} team."]]);
        }
        if ($player && $team && (int) $player->team_id !== (int) $team->id) {
            throw ValidationException::withMessages(['player_id' => ["{$player->full_name} is not in {$team->label()}."]]);
        }
        if ($player && $sport && (int) $player->sport_id !== (int) $sport->id) {
            throw ValidationException::withMessages(['player_id' => ["{$player->full_name} does not play {$sport->name}."]]);
        }

        // FR-06: Coaches are limited to their own teams.
        $scope = Access::teamScope($user);
        if ($scope !== null) {
            if ($team && ! in_array((int) $team->id, $scope, true)) {
                Access::deny('You can only report on teams you coach.');
            }
            if ($player && ! in_array((int) $player->team_id, $scope, true)) {
                Access::deny('You can only report on players in teams you coach.');
            }
        }

        $teamIds = Team::query()
            ->when($sport, fn ($q) => $q->where('sport_id', $sport->id))
            ->when($team, fn ($q) => $q->where('id', $team->id))
            ->when($player, fn ($q) => $q->where('id', $player->team_id))
            ->when($scope !== null, fn ($q) => $q->whereIn('id', $scope ?: [0]))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        $ctx = [
            'team_ids' => $teamIds,
            'player' => $player,
            'from' => $f['from'] ?? null,
            'to' => $f['to'] ?? null,
            'sport' => $sport ?? ($team ? Sport::find($team->sport_id) : ($player ? Sport::find($player->sport_id) : null)),
        ];

        $report = match ($f['type']) {
            'players' => $this->players($ctx),
            'teams' => $this->teams($ctx),
            'attendance' => $this->attendance($ctx),
            'matches' => $this->matches($ctx),
            'performance' => $this->performance($ctx),
        };

        return response()->json($report + [
            'type' => $f['type'],
            'filters' => [
                'sport' => $ctx['sport']?->name,
                'team' => $team?->label(),
                'player' => $player?->full_name,
                'from' => $ctx['from'],
                'to' => $ctx['to'],
            ],
            'record_count' => count($report['rows']),
            'generated_at' => now()->toIso8601String(),
            'empty_message' => 'No data matches these filters. Try a wider date range or another team.',
        ]);
    }

    /** Players: availability, matches played and attendance in the period. */
    private function players(array $ctx): array
    {
        $players = Player::query()
            ->with('team:id,name,category')
            ->where('is_archived', false)
            ->whereIn('team_id', $ctx['team_ids'] ?: [0])
            ->when($ctx['player'], fn ($q) => $q->where('id', $ctx['player']->id))
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'player_code', 'team_id', 'position', 'availability_status']);

        $ids = $players->pluck('id')->all();
        $played = $this->matchesPlayed($ids, $ctx);
        $attendance = $this->attendanceTotals($ids, $ctx);

        $rows = $players->map(fn (Player $p) => [
            'player' => $p->full_name,
            'player_code' => $p->player_code,
            'team' => $p->team?->label(),
            'position' => $p->position,
            'availability' => $p->availability_status,
            'matches_played' => (int) ($played[$p->id] ?? 0),
            'attendance_pct' => $attendance[$p->id]['pct'] ?? null,
        ])->values()->all();

        return [
            'title' => 'Players report',
            'columns' => [
                ['key' => 'player', 'label' => 'Player'],
                ['key' => 'player_code', 'label' => 'ID'],
                ['key' => 'team', 'label' => 'Team'],
                ['key' => 'position', 'label' => 'Position'],
                ['key' => 'availability', 'label' => 'Availability'],
                ['key' => 'matches_played', 'label' => 'Matches played', 'type' => 'number'],
                ['key' => 'attendance_pct', 'label' => 'Attendance %', 'type' => 'percent'],
            ],
            'rows' => $rows,
            'chart' => ['label_key' => 'player', 'series' => [
                ['key' => 'matches_played', 'label' => 'Matches played'],
                ['key' => 'attendance_pct', 'label' => 'Attendance %'],
            ]],
            'summary' => [
                ['label' => 'Players', 'value' => count($rows)],
                ['label' => 'Available', 'value' => collect($rows)->where('availability', 'Available')->count()],
                ['label' => 'Not available', 'value' => collect($rows)->where('availability', '!=', 'Available')->count()],
            ],
        ];
    }

    /** Teams: squad size, results, goals/points and training in the period. */
    private function teams(array $ctx): array
    {
        $teams = Team::with('sport:id,name')->whereIn('id', $ctx['team_ids'] ?: [0])->orderBy('name')->get();
        $ids = $teams->pluck('id')->all();

        $squad = DB::table('players')->where('is_archived', false)->whereIn('team_id', $ids ?: [0])
            ->groupBy('team_id')->select('team_id')->selectRaw('COUNT(*) as n')->pluck('n', 'team_id');

        $results = $this->dated(DB::table('matches'), 'match_date', $ctx)
            ->where('status', 'Completed')->whereIn('team_id', $ids ?: [0])
            ->groupBy('team_id')->select('team_id')
            ->selectRaw('COUNT(*) as played')
            ->selectRaw('SUM(CASE WHEN team_score > opponent_score THEN 1 ELSE 0 END) as won')
            ->selectRaw('SUM(CASE WHEN team_score = opponent_score THEN 1 ELSE 0 END) as drawn')
            ->selectRaw('SUM(CASE WHEN team_score < opponent_score THEN 1 ELSE 0 END) as lost')
            ->selectRaw('SUM(team_score) as scored')
            ->selectRaw('SUM(opponent_score) as conceded')
            ->get()->keyBy('team_id');

        $training = $this->dated(DB::table('training_sessions'), 'session_date', $ctx)
            ->where('status', '!=', 'Cancelled')->where('session_date', '<=', now()->toDateString())
            ->whereIn('team_id', $ids ?: [0])
            ->groupBy('team_id')->select('team_id')->selectRaw('COUNT(*) as n')->pluck('n', 'team_id');

        $attendance = $this->dated(DB::table('attendances')
            ->join('training_sessions', 'training_sessions.id', '=', 'attendances.training_session_id'), 'training_sessions.session_date', $ctx)
            ->where('training_sessions.status', '!=', 'Cancelled')->whereIn('training_sessions.team_id', $ids ?: [0])
            ->groupBy('training_sessions.team_id')->select('training_sessions.team_id')
            ->selectRaw('COUNT(*) as held')
            ->selectRaw("SUM(CASE WHEN attendances.status IN ('Present', 'Late') THEN 1 ELSE 0 END) as attended")
            ->get()->keyBy('team_id');

        $rows = $teams->map(function (Team $t) use ($squad, $results, $training, $attendance) {
            $r = $results->get($t->id);
            $a = $attendance->get($t->id);

            return [
                'team' => $t->label(),
                'sport' => $t->sport?->name,
                'players' => (int) ($squad[$t->id] ?? 0),
                'played' => (int) ($r->played ?? 0),
                'won' => (int) ($r->won ?? 0),
                'drawn' => (int) ($r->drawn ?? 0),
                'lost' => (int) ($r->lost ?? 0),
                'scored' => (int) ($r->scored ?? 0),
                'conceded' => (int) ($r->conceded ?? 0),
                'training_sessions' => (int) ($training[$t->id] ?? 0),
                'attendance_pct' => ($a && $a->held > 0) ? round($a->attended * 100 / $a->held, 1) : null,
            ];
        })->values()->all();

        return [
            'title' => 'Teams report',
            'columns' => [
                ['key' => 'team', 'label' => 'Team'],
                ['key' => 'sport', 'label' => 'Sport'],
                ['key' => 'players', 'label' => 'Players', 'type' => 'number'],
                ['key' => 'played', 'label' => 'Played', 'type' => 'number'],
                ['key' => 'won', 'label' => 'Won', 'type' => 'number'],
                ['key' => 'drawn', 'label' => 'Drawn', 'type' => 'number'],
                ['key' => 'lost', 'label' => 'Lost', 'type' => 'number'],
                ['key' => 'scored', 'label' => 'Scored', 'type' => 'number'],
                ['key' => 'conceded', 'label' => 'Conceded', 'type' => 'number'],
                ['key' => 'training_sessions', 'label' => 'Training sessions', 'type' => 'number'],
                ['key' => 'attendance_pct', 'label' => 'Attendance %', 'type' => 'percent'],
            ],
            'rows' => $rows,
            'chart' => ['label_key' => 'team', 'series' => [
                ['key' => 'won', 'label' => 'Won'],
                ['key' => 'played', 'label' => 'Played'],
                ['key' => 'scored', 'label' => 'Scored'],
                ['key' => 'attendance_pct', 'label' => 'Attendance %'],
                ['key' => 'players', 'label' => 'Players'],
            ]],
            'summary' => [
                ['label' => 'Teams', 'value' => count($rows)],
                ['label' => 'Matches played', 'value' => collect($rows)->sum('played')],
                ['label' => 'Wins', 'value' => collect($rows)->sum('won')],
            ],
        ];
    }

    /** Attendance: per player, sessions recorded by status and the FR-27 percentage. */
    private function attendance(array $ctx): array
    {
        $players = Player::query()->with('team:id,name,category')
            ->where('is_archived', false)
            ->whereIn('team_id', $ctx['team_ids'] ?: [0])
            ->when($ctx['player'], fn ($q) => $q->where('id', $ctx['player']->id))
            ->orderBy('full_name')->get(['id', 'full_name', 'player_code', 'team_id']);

        $totals = $this->attendanceTotals($players->pluck('id')->all(), $ctx);

        $rows = $players->map(function (Player $p) use ($totals) {
            $t = $totals[$p->id] ?? ['held' => 0, 'Present' => 0, 'Late' => 0, 'Absent' => 0, 'Excused' => 0, 'pct' => null];

            return [
                'player' => $p->full_name,
                'player_code' => $p->player_code,
                'team' => $p->team?->label(),
                'sessions' => $t['held'],
                'present' => $t['Present'],
                'late' => $t['Late'],
                'absent' => $t['Absent'],
                'excused' => $t['Excused'],
                'attendance_pct' => $t['pct'],
            ];
        })->filter(fn ($r) => $r['sessions'] > 0 || $ctx['player'] !== null)->values()->all();

        $held = collect($rows)->sum('sessions');
        $attended = collect($rows)->sum('present') + collect($rows)->sum('late');

        return [
            'title' => 'Attendance report',
            'columns' => [
                ['key' => 'player', 'label' => 'Player'],
                ['key' => 'player_code', 'label' => 'ID'],
                ['key' => 'team', 'label' => 'Team'],
                ['key' => 'sessions', 'label' => 'Sessions recorded', 'type' => 'number'],
                ['key' => 'present', 'label' => 'Present', 'type' => 'number'],
                ['key' => 'late', 'label' => 'Late', 'type' => 'number'],
                ['key' => 'absent', 'label' => 'Absent', 'type' => 'number'],
                ['key' => 'excused', 'label' => 'Excused', 'type' => 'number'],
                ['key' => 'attendance_pct', 'label' => 'Attendance %', 'type' => 'percent'],
            ],
            'rows' => $rows,
            'chart' => ['label_key' => 'player', 'series' => [
                ['key' => 'attendance_pct', 'label' => 'Attendance %'],
                ['key' => 'present', 'label' => 'Present'],
                ['key' => 'absent', 'label' => 'Absent'],
            ]],
            'summary' => [
                ['label' => 'Players', 'value' => count($rows)],
                ['label' => 'Attendance records', 'value' => $held],
                ['label' => 'Overall attendance', 'value' => $held > 0 ? round($attended * 100 / $held, 1).'%' : '—'],
            ],
        ];
    }

    /** Matches: every match in the period with its result; the chart counts results. */
    private function matches(array $ctx): array
    {
        $query = $this->dated(DB::table('matches'), 'matches.match_date', $ctx)
            ->join('teams', 'teams.id', '=', 'matches.team_id')
            ->whereIn('matches.team_id', $ctx['team_ids'] ?: [0])
            ->orderBy('matches.match_date')->orderBy('matches.match_time');
        if ($ctx['player']) {
            $query->join('match_player', 'match_player.match_id', '=', 'matches.id')
                ->where('match_player.player_id', $ctx['player']->id);
        }

        $rows = $query->get([
            'matches.match_date', 'matches.opponent_name', 'matches.home_away', 'matches.status',
            'matches.team_score', 'matches.opponent_score', 'teams.name as team_name', 'teams.category as team_category',
        ])->map(function ($m) {
            $done = $m->status === 'Completed';
            $result = ! $done ? '—' : ($m->team_score > $m->opponent_score ? 'Won' : ($m->team_score < $m->opponent_score ? 'Lost' : 'Drawn'));

            return [
                'date' => $m->match_date,
                'team' => $m->team_category ? "{$m->team_name} ({$m->team_category})" : $m->team_name,
                'opponent' => $m->opponent_name,
                'home_away' => ucfirst((string) $m->home_away),
                'status' => $m->status,
                'score' => $done ? "{$m->team_score} – {$m->opponent_score}" : '—',
                'result' => $result,
            ];
        })->values()->all();

        $byResult = collect($rows)->countBy('result');

        return [
            'title' => 'Matches report',
            'columns' => [
                ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
                ['key' => 'team', 'label' => 'Team'],
                ['key' => 'opponent', 'label' => 'Opponent'],
                ['key' => 'home_away', 'label' => 'Home/away'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'score', 'label' => 'Score'],
                ['key' => 'result', 'label' => 'Result'],
            ],
            'rows' => $rows,
            // The chart counts the Result column of the same rows (FR-42).
            'chart' => [
                'title' => 'Matches by result',
                'rows' => [
                    ['label' => 'Won', 'value' => (int) ($byResult['Won'] ?? 0)],
                    ['label' => 'Drawn', 'value' => (int) ($byResult['Drawn'] ?? 0)],
                    ['label' => 'Lost', 'value' => (int) ($byResult['Lost'] ?? 0)],
                    ['label' => 'Not played yet', 'value' => (int) ($byResult['—'] ?? 0)],
                ],
            ],
            'summary' => [
                ['label' => 'Matches', 'value' => count($rows)],
                ['label' => 'Completed', 'value' => collect($rows)->where('status', 'Completed')->count()],
                ['label' => 'Won', 'value' => (int) ($byResult['Won'] ?? 0)],
            ],
        ];
    }

    /** Performance: each player's totals per indicator of one sport (FR-36 figures for the period). */
    private function performance(array $ctx): array
    {
        $sport = $ctx['sport'];
        if (! $sport) {
            throw ValidationException::withMessages(['sport_id' => ['Choose a sport or a team: each sport has its own performance indicators.']]);
        }

        $base = $this->dated(DB::table('player_statistics')
            ->join('matches', 'matches.id', '=', 'player_statistics.match_id'), 'matches.match_date', $ctx)
            ->where('matches.sport_id', $sport->id)
            ->whereIn('matches.team_id', $ctx['team_ids'] ?: [0])
            ->when($ctx['player'], fn ($q) => $q->where('player_statistics.player_id', $ctx['player']->id));

        $totals = (clone $base)
            ->groupBy('player_statistics.player_id', 'player_statistics.sport_indicator_id')
            ->select('player_statistics.player_id', 'player_statistics.sport_indicator_id')
            ->selectRaw('SUM(player_statistics.value) as total')
            ->get();
        $appearances = (clone $base)
            ->groupBy('player_statistics.player_id')
            ->select('player_statistics.player_id')
            ->selectRaw('COUNT(DISTINCT player_statistics.match_id) as n')
            ->pluck('n', 'player_id');

        $indicators = SportIndicator::where('sport_id', $sport->id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $totals->pluck('sport_indicator_id')->unique()->all() ?: [0]))
            ->orderBy('sort_order')->orderBy('name')->get();

        $players = Player::with('team:id,name,category')->whereIn('id', $totals->pluck('player_id')->unique()->all() ?: [0])
            ->orderBy('full_name')->get(['id', 'full_name', 'player_code', 'team_id']);
        $byPlayer = $totals->groupBy('player_id');

        $rows = $players->map(function (Player $p) use ($indicators, $byPlayer, $appearances) {
            $row = [
                'player' => $p->full_name,
                'player_code' => $p->player_code,
                'team' => $p->team?->label(),
                'appearances' => (int) ($appearances[$p->id] ?? 0),
            ];
            $mine = ($byPlayer->get($p->id) ?? collect())->keyBy('sport_indicator_id');
            foreach ($indicators as $ind) {
                $row['ind_'.$ind->id] = (int) ($mine->get($ind->id)->total ?? 0);
            }

            return $row;
        })->values()->all();

        $indicatorColumns = $indicators->map(fn ($i) => ['key' => 'ind_'.$i->id, 'label' => $i->name, 'type' => 'number'])->values()->all();

        return [
            'title' => "{$sport->name} performance report",
            'columns' => array_merge([
                ['key' => 'player', 'label' => 'Player'],
                ['key' => 'player_code', 'label' => 'ID'],
                ['key' => 'team', 'label' => 'Team'],
                ['key' => 'appearances', 'label' => 'Matches with statistics', 'type' => 'number'],
            ], $indicatorColumns),
            'rows' => $rows,
            'chart' => ['label_key' => 'player', 'series' => array_map(fn ($c) => ['key' => $c['key'], 'label' => $c['label']], $indicatorColumns)
                ?: [['key' => 'appearances', 'label' => 'Matches with statistics']]],
            'summary' => array_merge(
                [['label' => 'Players', 'value' => count($rows)]],
                array_map(fn ($c) => ['label' => 'Total '.mb_strtolower($c['label']), 'value' => collect($rows)->sum($c['key'])], array_slice($indicatorColumns, 0, 3)),
            ),
        ];
    }

    /** Completed matches each player took part in, within the period. */
    private function matchesPlayed(array $playerIds, array $ctx): Collection
    {
        return $this->dated(DB::table('match_player')
            ->join('matches', 'matches.id', '=', 'match_player.match_id'), 'matches.match_date', $ctx)
            ->where('matches.status', 'Completed')
            ->whereIn('match_player.player_id', $playerIds ?: [0])
            ->groupBy('match_player.player_id')
            ->select('match_player.player_id')->selectRaw('COUNT(*) as n')
            ->pluck('n', 'player_id');
    }

    /** Attendance counts by status per player within the period (cancelled sessions excluded, FR-27). */
    private function attendanceTotals(array $playerIds, array $ctx): array
    {
        $rows = $this->dated(DB::table('attendances')
            ->join('training_sessions', 'training_sessions.id', '=', 'attendances.training_session_id'), 'training_sessions.session_date', $ctx)
            ->where('training_sessions.status', '!=', 'Cancelled')
            ->whereIn('attendances.player_id', $playerIds ?: [0])
            ->groupBy('attendances.player_id', 'attendances.status')
            ->select('attendances.player_id', 'attendances.status')->selectRaw('COUNT(*) as n')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[$r->player_id] ??= ['held' => 0, 'Present' => 0, 'Late' => 0, 'Absent' => 0, 'Excused' => 0];
            $out[$r->player_id][$r->status] = (int) $r->n;
            $out[$r->player_id]['held'] += (int) $r->n;
        }
        foreach ($out as $id => $t) {
            $out[$id]['pct'] = $t['held'] > 0 ? round(($t['Present'] + $t['Late']) * 100 / $t['held'], 1) : null;
        }

        return $out;
    }

    private function dated($query, string $column, array $ctx)
    {
        return $query
            ->when($ctx['from'], fn ($q) => $q->where($column, '>=', $ctx['from']))
            ->when($ctx['to'], fn ($q) => $q->where($column, '<=', $ctx['to']));
    }
}
