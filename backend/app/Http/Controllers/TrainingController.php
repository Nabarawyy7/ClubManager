<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Team;
use App\Models\TrainingSession;
use App\Support\Access;
use App\Support\AttendanceStats;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * UC-08 Schedule Training Session (FR-23, FR-24) and UC-09 Record Attendance (FR-25 to FR-27).
 */
class TrainingController extends Controller
{
    /** FR-27: sessions with attendance counts, filterable by sport, team, status and dates. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewTraining($user)) {
            Access::deny('You do not have permission to view training sessions.');
        }

        $filters = $request->validate([
            'sport_id' => ['nullable', 'integer'],
            'team_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['Scheduled', 'Cancelled'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'The end date must be on or after the start date.',
        ]);

        $query = TrainingSession::query()
            ->with('team:id,name,category,sport_id', 'team.sport:id,name')
            ->withCount([
                'attendances as attendance_recorded',
                'attendances as attended' => fn ($q) => $q->whereIn('status', ['Present', 'Late']),
            ])
            ->orderBy('session_date')
            ->orderBy('start_time');

        if (! empty($filters['team_id'])) {
            $query->where('team_id', $filters['team_id']);
        }
        if (! empty($filters['sport_id'])) {
            $query->whereHas('team', fn ($q) => $q->where('sport_id', $filters['sport_id']));
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['from'])) {
            $query->where('session_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('session_date', '<=', $filters['to']);
        }

        $scope = Access::teamScope($user);
        if ($scope !== null) {
            $query->whereIn('team_id', $scope);
        }

        return response()->json(['data' => $query->limit(500)->get()]);
    }

    /** Session details, the team roster and saved attendance (UC-09 steps 1-4). */
    public function show(Request $request, TrainingSession $session): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewTraining($user) || ! Access::canSeeTeam($user, (int) $session->team_id)) {
            Access::deny('You do not have access to this training session.');
        }

        $session->load('team:id,name,category,sport_id', 'team.sport:id,name');

        $attendance = Attendance::with('recordedBy:id,name')
            ->where('training_session_id', $session->id)
            ->get()
            ->keyBy('player_id');

        // FR-25: only players currently registered in the team.
        $roster = Player::where('team_id', $session->team_id)
            ->where('is_archived', false)
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'player_code', 'position', 'availability_status'])
            ->map(fn (Player $p) => [
                'id' => $p->id,
                'full_name' => $p->full_name,
                'player_code' => $p->player_code,
                'position' => $p->position,
                'availability_status' => $p->availability_status,
                'attendance' => $attendance->get($p->id)?->status,
            ]);

        // Players who attended earlier but have since left the team (kept for history).
        $former = $attendance->reject(fn ($a) => $roster->contains('id', $a->player_id))
            ->map(fn (Attendance $a) => [
                'player' => Player::find($a->player_id, ['id', 'full_name', 'player_code']),
                'status' => $a->status,
            ])->values();

        $history = AuditLog::with('user:id,name')
            ->where('auditable_type', 'training')
            ->where('auditable_id', $session->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return response()->json([
            'data' => $session,
            'roster' => $roster,
            'former_players' => $former,
            'history' => $history,
            'permissions' => [
                'can_schedule' => Access::canScheduleTraining($user, (int) $session->team_id),
                'can_record_attendance' => Access::canRecordAttendance($user, (int) $session->team_id),
            ],
            'attendance_blocked_reason' => $this->attendanceBlockedReason($session),
        ]);
    }

    /** FR-23: create a training session. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validateSession($request);
        $team = Team::findOrFail($data['team_id']);

        if (! Access::canScheduleTraining($request->user(), (int) $team->id)) {
            Access::deny('You can only schedule training for teams you have access to.');
        }
        if (! $team->is_active) {
            throw ValidationException::withMessages(['team_id' => ["{$team->label()} is deactivated."]]);
        }
        $this->ensureNoOverlap($team, $data);

        $session = DB::transaction(function () use ($data, $request, $team) {
            $session = TrainingSession::create($data + [
                'status' => 'Scheduled',
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            Audit::log(
                $request->user(),
                'created',
                $session,
                "Scheduled training for {$team->label()} on {$session->session_date}."
            );

            return $session;
        });

        return response()->json([
            'data' => $session->load('team:id,name,category'),
            'message' => 'Training session scheduled for '.$team->label().'.',
        ], 201);
    }

    /** FR-24: edit a session that is not cancelled. */
    public function update(Request $request, TrainingSession $session): JsonResponse
    {
        $this->authorizeSchedule($request, $session);

        if ($session->isCancelled()) {
            return response()->json(['message' => 'A cancelled session cannot be edited.'], 422);
        }

        $data = $this->validateSession($request, editing: true);
        $data['team_id'] = $session->team_id;

        // Moving a session that already has attendance would make that attendance wrong.
        $moved = $data['session_date'] !== $session->session_date
            || $data['start_time'] !== $this->normalTime($session->start_time)
            || $data['end_time'] !== $this->normalTime($session->end_time);
        if ($moved && $session->attendances()->exists()) {
            throw ValidationException::withMessages(['session_date' => [
                'Attendance is already saved for this session, so its date and times cannot change. Cancel it and schedule a new one instead.',
            ]]);
        }

        $this->ensureNoOverlap($session->team, $data, $session->id);

        DB::transaction(function () use ($session, $data, $request) {
            $session->fill($data);
            $changes = Audit::diff($session);
            $session->updated_by = $request->user()->id;
            $session->save();
            if ($changes !== []) {
                Audit::log($request->user(), 'updated', $session, 'Updated session details.', $changes);
            }
        });

        return response()->json(['data' => $session->fresh(), 'message' => 'Training session updated.']);
    }

    /** FR-24: cancel; a session with attendance needs confirmation and keeps it. */
    public function cancel(Request $request, TrainingSession $session): JsonResponse
    {
        $this->authorizeSchedule($request, $session);

        if ($session->isCancelled()) {
            return response()->json(['message' => 'This session is already cancelled.'], 422);
        }

        $recorded = $session->attendances()->count();
        if ($recorded > 0 && ! $request->boolean('confirm')) {
            return response()->json([
                'message' => "Attendance is saved for {$recorded} player(s). Confirm to cancel; the attendance is kept and marked as cancelled.",
                'needs_confirmation' => true,
                'attendance_recorded' => $recorded,
            ], 409);
        }

        DB::transaction(function () use ($session, $request, $recorded) {
            $session->forceFill(['status' => 'Cancelled', 'updated_by' => $request->user()->id])->save();
            Audit::log(
                $request->user(),
                'cancelled',
                $session,
                'Cancelled training session'.($recorded ? " (attendance for {$recorded} kept)." : '.')
            );
        });

        return response()->json(['data' => $session->fresh(), 'message' => 'The training session was cancelled.']);
    }

    /** FR-25 / FR-26: record or correct attendance (UC-09). */
    public function recordAttendance(Request $request, TrainingSession $session): JsonResponse
    {
        if (! Access::canRecordAttendance($request->user(), (int) $session->team_id)) {
            Access::deny('Only a coach of this team or staff with the training module can record attendance.');
        }
        if ($reason = $this->attendanceBlockedReason($session)) {
            return response()->json(['message' => $reason], 422);
        }

        $data = $request->validate([
            'records' => ['required', 'array', 'min:1'],
            'records.*.player_id' => ['required', 'integer', 'distinct'],
            'records.*.status' => ['required', Rule::in(config('clubmanager.attendance_statuses'))],
        ], [
            'records.required' => 'Mark at least one player.',
            'records.min' => 'Mark at least one player.',
            'records.*.status.in' => 'Attendance must be Present, Absent, Late, or Excused.',
            'records.*.player_id.distinct' => 'A player was marked more than once.',
        ]);

        $ids = array_map(fn ($r) => (int) $r['player_id'], $data['records']);
        $players = Player::whereIn('id', $ids)->get()->keyBy('id');

        // FR-25: only players currently registered in the session's team.
        $invalid = [];
        foreach ($ids as $id) {
            $p = $players->get($id);
            if ($p === null || (int) $p->team_id !== (int) $session->team_id || $p->is_archived) {
                $invalid[] = $p?->full_name ?? "player #{$id}";
            }
        }
        if ($invalid !== []) {
            throw ValidationException::withMessages(['records' => [
                'Not registered in this team: '.implode(', ', $invalid).'.',
            ]]);
        }

        $existing = $session->attendances()->get()->keyBy('player_id');
        $changes = [];

        DB::transaction(function () use ($data, $session, $request, $existing, $players, &$changes) {
            foreach ($data['records'] as $record) {
                $playerId = (int) $record['player_id'];
                $old = $existing->get($playerId)?->status;
                if ($old === $record['status']) {
                    continue;
                }
                Attendance::updateOrCreate(
                    ['training_session_id' => $session->id, 'player_id' => $playerId],
                    ['status' => $record['status'], 'recorded_by' => $request->user()->id],
                );
                $changes[$players[$playerId]->full_name] = ['from' => $old, 'to' => $record['status']];
            }

            if ($changes !== []) {
                // FR-26: corrections record the user and the time.
                $corrected = $existing->isNotEmpty();
                Audit::log(
                    $request->user(),
                    $corrected ? 'attendance_corrected' : 'attendance_recorded',
                    $session,
                    ($corrected ? 'Corrected' : 'Recorded').' attendance for '.count($changes).' player(s).',
                    $changes
                );
            }
        });

        return response()->json([
            'message' => $changes === [] ? 'Nothing changed.' : 'Attendance saved for '.count($changes).' player(s).',
            'changed' => count($changes),
        ]);
    }

    /** FR-27: attendance percentage for every player of a team. */
    public function teamAttendance(Request $request, Team $team): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewTraining($user) || ! Access::canSeeTeam($user, (int) $team->id)) {
            Access::deny('You do not have access to this team.');
        }

        $players = $team->activePlayers()->orderBy('full_name')->get(['id', 'full_name', 'player_code']);
        $stats = AttendanceStats::forPlayers($players->pluck('id')->all());

        return response()->json([
            'team' => ['id' => $team->id, 'name' => $team->label()],
            'sessions_held' => $team->trainingSessions()
                ->where('status', 'Scheduled')
                ->where('session_date', '<=', now()->toDateString())
                ->count(),
            'data' => $players->map(fn (Player $p) => [
                'id' => $p->id,
                'full_name' => $p->full_name,
                'player_code' => $p->player_code,
            ] + $stats[$p->id]),
        ]);
    }

    private function attendanceBlockedReason(TrainingSession $session): ?string
    {
        if ($session->isCancelled()) {
            return 'This session was cancelled, so attendance cannot be changed.';
        }
        if (! $session->hasStarted()) {
            return "Attendance cannot be recorded for a future session ({$session->session_date}).";
        }

        return null;
    }

    private function validateSession(Request $request, bool $editing = false): array
    {
        $data = $request->validate([
            'team_id' => [$editing ? 'nullable' : 'required', 'integer', 'exists:teams,id'],
            'session_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'location' => ['nullable', 'string', 'max:150'],
        ], [
            'team_id.required' => 'Choose a team.',
            'session_date.required' => 'Enter the session date.',
            'session_date.date_format' => 'Enter the date as YYYY-MM-DD.',
            'start_time.required' => 'Enter the start time.',
            'start_time.date_format' => 'Enter the time as HH:MM (24-hour).',
            'end_time.required' => 'Enter the end time.',
            'end_time.date_format' => 'Enter the time as HH:MM (24-hour).',
            'end_time.after' => 'The end time must be after the start time.',
        ]);

        $data['start_time'] .= ':00';
        $data['end_time'] .= ':00';
        $data['location'] = isset($data['location']) ? trim($data['location']) : null;

        return $data;
    }

    /** FR-23: two sessions of the same team cannot overlap; show the conflicting one. */
    private function ensureNoOverlap(Team $team, array $data, ?int $ignoreId = null): void
    {
        $clash = TrainingSession::where('team_id', $team->id)
            ->where('session_date', $data['session_date'])
            ->where('status', '!=', 'Cancelled')
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages([
                'start_time' => [sprintf(
                    '%s already has training on %s from %s to %s%s.',
                    $team->label(),
                    $clash->session_date,
                    substr($clash->start_time, 0, 5),
                    substr($clash->end_time, 0, 5),
                    $clash->location ? " at {$clash->location}" : '',
                )],
            ])->status(422);
        }
    }

    private function normalTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }

    private function authorizeSchedule(Request $request, TrainingSession $session): void
    {
        if (! Access::canScheduleTraining($request->user(), (int) $session->team_id)) {
            Access::deny('You do not have permission to change this training session.');
        }
    }
}
