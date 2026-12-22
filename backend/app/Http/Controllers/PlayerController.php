<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Player;
use App\Models\Team;
use App\Support\Access;
use App\Support\AttendanceStats;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * UC-07 Register and Manage Players (FR-16 to FR-20).
 */
class PlayerController extends Controller
{
    /** FR-19: search by name or ID; filter by sport, team, availability. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewPlayers($user)) {
            Access::deny('You do not have permission to view players.');
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sport_id' => ['nullable', 'integer'],
            'team_id' => ['nullable', 'integer'],
            'availability_status' => ['nullable', Rule::in(config('clubmanager.availability_statuses'))],
            'archived' => ['nullable', Rule::in(['exclude', 'include', 'only'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Player::query()
            ->with(['sport:id,name', 'team:id,name,category'])
            ->orderBy('full_name');

        if (! empty($filters['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';
            $query->where(fn ($q) => $q->where('full_name', 'like', $term)->orWhere('player_code', 'like', $term));
        }
        foreach (['sport_id', 'team_id', 'availability_status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        match ($filters['archived'] ?? 'exclude') {
            'only' => $query->where('is_archived', true),
            'include' => null,
            default => $query->where('is_archived', false),
        };

        // FR-06 / FR-19: a Coach only sees players of their assigned teams.
        $scope = Access::teamScope($user);
        if ($scope !== null) {
            $query->whereIn('team_id', $scope);
        }

        return response()->json($query->paginate($filters['per_page'] ?? 25));
    }

    /** FR-20: player profile. */
    public function show(Request $request, Player $player): JsonResponse
    {
        $this->authorizeView($request, $player);

        $player->load(['sport:id,name', 'team:id,name,category', 'updatedBy:id,name']);

        $matches = $player->matches()
            ->with('team:id,name,category')
            ->orderByDesc('match_date')
            ->get(['matches.id', 'matches.team_id', 'opponent_name', 'match_date', 'status', 'team_score', 'opponent_score']);

        $history = AuditLog::with('user:id,name')
            ->where('auditable_type', 'player')
            ->where('auditable_id', $player->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        // FR-27: attendance history per player.
        $attendance = $player->attendances()
            ->join('training_sessions', 'training_sessions.id', '=', 'attendances.training_session_id')
            ->orderByDesc('training_sessions.session_date')
            ->limit(30)
            ->get([
                'attendances.id', 'attendances.status', 'training_sessions.id as training_session_id',
                'training_sessions.session_date', 'training_sessions.status as session_status',
            ]);
        $stats = AttendanceStats::forPlayer($player->id);

        return response()->json([
            'data' => $player,
            'matches' => $matches,
            'attendance' => $attendance,
            'summary' => [
                'matches_played' => $matches->where('status', 'Completed')->count(),
                'attendance_percentage' => $stats['percentage'],
                'sessions_held' => $stats['sessions_held'],
                'sessions_attended' => $stats['attended'],
                // Performance statistics arrive with UC-15.
                'statistics' => null,
            ],
            'history' => $history,
            'can_manage' => Access::canManagePlayers($request->user()),
            'can_update_availability' => ! $player->is_archived
                && Access::canUpdateAvailability($request->user(), (int) $player->team_id),
        ]);
    }

    /**
     * UC-12 / FR-37: set a player's availability with an optional note and expected return date.
     * The note is administrative: the system gives no diagnosis or treatment advice.
     */
    public function updateAvailability(Request $request, Player $player): JsonResponse
    {
        if (! Access::canUpdateAvailability($request->user(), (int) $player->team_id)) {
            Access::deny('You do not have permission to update this player\'s availability.');
        }
        if ($player->is_archived) {
            return response()->json(['message' => 'Archived players cannot be updated.'], 422);
        }

        $data = $request->validate([
            'availability_status' => ['required', Rule::in(config('clubmanager.availability_statuses'))],
            'availability_note' => ['nullable', 'string', 'max:255'],
            'expected_return_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [
            'availability_status.required' => 'Choose an availability status.',
            'availability_status.in' => 'Availability must be Available, Injured, Suspended, or Unavailable.',
            'availability_note.max' => 'Keep the note under 255 characters.',
            'expected_return_date.date_format' => 'Enter the return date as YYYY-MM-DD.',
            'expected_return_date.after_or_equal' => 'The expected return date cannot be before today.',
        ]);

        // An Available player has nothing to return from, so the note and date are cleared.
        if ($data['availability_status'] === 'Available') {
            $data['availability_note'] = null;
            $data['expected_return_date'] = null;
        } else {
            $note = trim((string) ($data['availability_note'] ?? ''));
            $data['availability_note'] = $note === '' ? null : $note;
            $data['expected_return_date'] ??= null;
        }

        DB::transaction(function () use ($player, $data, $request) {
            $player->fill($data);
            $changes = Audit::diff($player);
            if ($changes === []) {
                return;
            }
            $player->availability_updated_at = now();
            $player->updated_by = $request->user()->id;
            $player->save();
            Audit::log(
                $request->user(),
                'availability',
                $player,
                "Set availability to {$player->availability_status}"
                .($player->expected_return_date ? ", expected back {$player->expected_return_date}" : '').'.',
                $changes
            );
        });

        return response()->json([
            'data' => $player->fresh()->load(['sport:id,name', 'team:id,name,category']),
            'message' => "{$player->full_name} is now {$player->availability_status}.",
        ]);
    }

    /** UC-12 / FR-39: players who are currently not Available, by sport and team. */
    public function unavailable(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewPlayers($user)) {
            Access::deny('You do not have permission to view players.');
        }

        $filters = $request->validate([
            'sport_id' => ['nullable', 'integer'],
            'team_id' => ['nullable', 'integer'],
            'availability_status' => ['nullable', Rule::in(array_diff(config('clubmanager.availability_statuses'), ['Available']))],
        ]);

        $query = Player::query()
            ->with(['sport:id,name', 'team:id,name,category', 'updatedBy:id,name'])
            ->where('is_archived', false)
            ->where('availability_status', '!=', 'Available')
            ->orderBy('sport_id')->orderBy('team_id')->orderBy('full_name');

        foreach (['sport_id', 'team_id', 'availability_status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        // FR-39 is limited by FR-06 for Coaches.
        $scope = Access::teamScope($user);
        if ($scope !== null) {
            $query->whereIn('team_id', $scope);
        }

        $players = $query->get([
            'id', 'player_code', 'full_name', 'sport_id', 'team_id', 'position', 'availability_status',
            'availability_note', 'expected_return_date', 'availability_updated_at', 'updated_by',
        ]);
        $today = now()->toDateString();

        return response()->json([
            'data' => $players->map(fn (Player $p) => $p->toArray() + [
                // A return date that has passed is a reminder to review the status.
                'return_overdue' => $p->expected_return_date !== null && $p->expected_return_date < $today,
                'can_update' => Access::canUpdateAvailability($user, (int) $p->team_id),
            ])->values(),
            'counts' => $players->countBy('availability_status'),
        ]);
    }

    /** FR-16: register a player. */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeManage($request);

        $data = $this->validatePlayer($request);

        $player = DB::transaction(function () use ($data, $request) {
            $player = Player::create($data + [
                'availability_updated_at' => now(),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            Audit::log($request->user(), 'created', $player, "Registered {$player->full_name} ({$player->player_code}).");

            return $player;
        });

        return response()->json([
            'data' => $player->load(['sport:id,name', 'team:id,name,category']),
            'message' => "{$player->full_name} was registered.",
        ], 201);
    }

    /** FR-17: edit a profile; the change is saved with the user and time. */
    public function update(Request $request, Player $player): JsonResponse
    {
        $this->authorizeManage($request);

        if ($player->is_archived) {
            return response()->json(['message' => 'Archived players cannot be edited.'], 422);
        }

        $data = $this->validatePlayer($request, $player);

        DB::transaction(function () use ($player, $data, $request) {
            $player->fill($data);
            if ($player->isDirty('availability_status')) {
                // Keep the UC-12 details consistent when the status is changed from the profile form.
                $player->availability_updated_at = now();
                if ($player->isAvailable()) {
                    $player->availability_note = null;
                    $player->expected_return_date = null;
                }
            }
            $changes = Audit::diff($player);
            unset($changes['availability_updated_at']);
            if ($changes === []) {
                return;
            }
            $player->updated_by = $request->user()->id;
            $player->save();
            Audit::log($request->user(), 'updated', $player, 'Updated '.implode(', ', array_keys($changes)).'.', $changes);
        });

        return response()->json([
            'data' => $player->fresh()->load(['sport:id,name', 'team:id,name,category']),
            'message' => "{$player->full_name}'s profile was updated.",
        ]);
    }

    /** FR-18 / UC-07 A3: transfer to another team of the same sport. */
    public function transfer(Request $request, Player $player): JsonResponse
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
        ], [
            'team_id.required' => 'Choose the team to transfer the player to.',
            'team_id.exists' => 'The selected team does not exist.',
        ]);

        if ($player->is_archived) {
            throw ValidationException::withMessages(['team_id' => ['Archived players cannot be transferred.']]);
        }

        $target = Team::with('sport:id,name')->findOrFail($data['team_id']);
        $player->loadMissing('sport:id,name');

        // E4: transfer to a team of a different sport is rejected.
        if ((int) $target->sport_id !== (int) $player->sport_id) {
            throw ValidationException::withMessages(['team_id' => [
                "Transfer rejected: {$target->label()} plays {$target->sport->name}, but {$player->full_name} is registered for {$player->sport->name}.",
            ]]);
        }
        if ((int) $target->id === (int) $player->team_id) {
            throw ValidationException::withMessages(['team_id' => ["{$player->full_name} is already in {$target->label()}."]]);
        }
        if (! $target->is_active) {
            throw ValidationException::withMessages(['team_id' => ["{$target->label()} is deactivated."]]);
        }

        $fromTeam = $player->team()->first();

        DB::transaction(function () use ($player, $target, $fromTeam, $request) {
            $player->team_id = $target->id;
            $player->updated_by = $request->user()->id;
            $player->save();
            Audit::log(
                $request->user(),
                'transferred',
                $player,
                "Transferred from {$fromTeam?->label()} to {$target->label()}.",
                ['team_id' => ['from' => $fromTeam?->id, 'to' => $target->id]]
            );
        });

        return response()->json([
            'data' => $player->fresh()->load(['sport:id,name', 'team:id,name,category']),
            'message' => "{$player->full_name} was transferred to {$target->label()}.",
        ]);
    }

    /** FR-18 / UC-07 A4: archive; history is kept. */
    public function archive(Request $request, Player $player): JsonResponse
    {
        $this->authorizeManage($request);

        if ($player->is_archived) {
            return response()->json(['message' => "{$player->full_name} is already archived."], 422);
        }

        DB::transaction(function () use ($player, $request) {
            $player->forceFill([
                'is_archived' => true,
                'archived_at' => now(),
                'updated_by' => $request->user()->id,
            ])->save();
            Audit::log($request->user(), 'archived', $player, "Archived {$player->full_name}.");
        });

        return response()->json([
            'data' => $player->fresh(),
            'message' => "{$player->full_name} was archived. Their history is kept.",
        ]);
    }

    /** UC-14 Validate Submitted Data for players (FR-16, FR-43). */
    private function validatePlayer(Request $request, ?Player $player = null): array
    {
        // Player IDs are stored in upper case so "fb-001" and "FB-001" count as the same ID.
        if (is_string($request->input('player_code'))) {
            $request->merge(['player_code' => strtoupper(trim($request->input('player_code')))]);
        }

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'player_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('players', 'player_code')->ignore($player?->id)],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'position' => ['nullable', 'string', 'max:60'],
            'availability_status' => ['required', Rule::in(config('clubmanager.availability_statuses'))],
        ], [
            'full_name.required' => 'Enter the player\'s full name.',
            'player_code.required' => 'Enter the player ID.',
            'player_code.unique' => 'This player ID is already used by another player.',
            'player_code.regex' => 'The player ID can only contain letters, numbers, and dashes.',
            'date_of_birth.required' => 'Enter the date of birth.',
            'date_of_birth.date_format' => 'Enter the date of birth as YYYY-MM-DD.',
            'date_of_birth.before_or_equal' => 'The date of birth cannot be in the future.',
            'sport_id.required' => 'Choose a sport.',
            'team_id.required' => 'Choose a team.',
            'availability_status.required' => 'Choose an availability status.',
            'availability_status.in' => 'Availability must be Available, Injured, Suspended, or Unavailable.',
        ]);

        // E3: the team must belong to the chosen sport.
        $team = Team::find($data['team_id']);
        if ((int) $team->sport_id !== (int) $data['sport_id']) {
            throw ValidationException::withMessages([
                'team_id' => ['The selected team does not belong to the selected sport.'],
            ]);
        }
        $teamChanged = $player === null || (int) $player->team_id !== (int) $team->id;
        if ($teamChanged && ! $team->is_active) {
            throw ValidationException::withMessages(['team_id' => ["{$team->label()} is deactivated. Choose an active team."]]);
        }

        $data['full_name'] = trim($data['full_name']);

        return $data;
    }

    private function authorizeView(Request $request, Player $player): void
    {
        $user = $request->user();
        if (! Access::canViewPlayers($user) || ! Access::canSeeTeam($user, (int) $player->team_id)) {
            Access::deny('You do not have access to this player.');
        }
    }

    private function authorizeManage(Request $request): void
    {
        if (! Access::canManagePlayers($request->user())) {
            Access::deny('You do not have permission to register or change players.');
        }
    }
}
