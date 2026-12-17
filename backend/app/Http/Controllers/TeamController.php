<?php

namespace App\Http\Controllers;

use App\Models\Sport;
use App\Models\Team;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Teams (FR-11 to FR-15).
 */
class TeamController extends Controller
{
    /** FR-15: team list with sport, category, coaches and player count; filterable by sport. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'sport_id' => ['nullable', 'integer'],
            'include_inactive' => ['nullable', 'boolean'],
        ]);

        $scope = Access::teamScope($request->user());

        $query = Team::query()
            ->with(['sport:id,name', 'coaches:users.id,users.name'])
            ->withCount('activePlayers as players_count')
            ->orderBy('sport_id')
            ->orderBy('name');

        if ($request->filled('sport_id')) {
            $query->where('sport_id', $request->integer('sport_id'));
        }
        if (! $request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }
        if ($scope !== null) {
            $query->whereIn('id', $scope);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        $data = $this->validateTeam($request);
        $this->ensureUnique($data);

        $team = Team::create($data + ['is_active' => true]);

        return response()->json([
            'data' => $team->load('sport:id,name'),
            'message' => "Team {$team->label()} was created.",
        ], 201);
    }

    /** FR-12: Admin, or Staff with the teams module. */
    public function update(Request $request, Team $team): JsonResponse
    {
        if (! Access::canEditTeams($request->user())) {
            Access::deny('You do not have permission to edit teams.');
        }

        $data = $this->validateTeam($request, $team);

        if (array_key_exists('is_active', $data) && ! $request->user()->isAdmin()) {
            Access::deny('Only the club administrator can deactivate teams.');
        }

        // FR-12: the sport can't change once the team has players or matches.
        if ((int) $data['sport_id'] !== (int) $team->sport_id) {
            $deps = $this->dependencies($team);
            if (array_sum($deps) > 0) {
                throw ValidationException::withMessages([
                    'sport_id' => ["The sport can't be changed because this team already has {$this->describe($deps)}."],
                ]);
            }
        }

        $this->ensureUnique($data, $team->id);
        $team->update($data);

        return response()->json([
            'data' => $team->fresh()->load('sport:id,name'),
            'message' => "Team {$team->label()} was updated.",
        ]);
    }

    /** FR-14 / FR-45: a team with players, matches or training sessions can only be deactivated. */
    public function destroy(Request $request, Team $team): JsonResponse
    {
        $this->adminOnly($request);

        $deps = $this->dependencies($team);
        if (array_sum($deps) > 0) {
            return response()->json([
                'message' => "Team {$team->label()} has {$this->describe($deps)}, so it can't be deleted. Deactivate it instead.",
                'dependencies' => $deps,
                'can_deactivate' => true,
            ], 409);
        }

        $team->coaches()->detach();
        $team->delete();

        return response()->json(['message' => "Team {$team->label()} was deleted."]);
    }

    /** FR-13: assign a coach to a team. */
    public function assignCoach(Request $request, Team $team): JsonResponse
    {
        $this->adminOnly($request);

        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']], [
            'user_id.required' => 'Choose a coach.',
            'user_id.exists' => 'The selected user does not exist.',
        ]);

        $coach = User::findOrFail($data['user_id']);
        if (! $coach->isCoach()) {
            throw ValidationException::withMessages(['user_id' => ["{$coach->name} does not have the Coach role."]]);
        }
        if ($team->coaches()->whereKey($coach->id)->exists()) {
            throw ValidationException::withMessages(['user_id' => ["{$coach->name} is already assigned to this team."]]);
        }

        $team->coaches()->attach($coach->id);

        return response()->json([
            'data' => $team->load('coaches:users.id,users.name'),
            'message' => "{$coach->name} now coaches {$team->label()}.",
        ]);
    }

    public function removeCoach(Request $request, Team $team, User $user): JsonResponse
    {
        $this->adminOnly($request);

        if (! $team->coaches()->whereKey($user->id)->exists()) {
            return response()->json(['message' => "{$user->name} is not assigned to this team."], 404);
        }

        $team->coaches()->detach($user->id);

        return response()->json([
            'data' => $team->load('coaches:users.id,users.name'),
            'message' => "{$user->name} was removed from {$team->label()}.",
        ]);
    }

    /** Active coaches, for the assign-coach picker. */
    public function coaches(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        return response()->json([
            'data' => User::where('role', 'coach')->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    private function validateTeam(Request $request, ?Team $team = null): array
    {
        $data = $request->validate([
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'name' => ['required', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'sport_id.required' => 'Choose the sport this team plays.',
            'sport_id.exists' => 'The selected sport does not exist.',
            'name.required' => 'Enter the team name.',
        ]);

        $data['name'] = trim($data['name']);
        $data['category'] = trim($data['category'] ?? '');

        $sport = Sport::find($data['sport_id']);
        if ($team === null && ! $sport->is_active) {
            throw ValidationException::withMessages(['sport_id' => ["{$sport->name} is deactivated. Choose an active sport."]]);
        }

        return $data;
    }

    /** FR-11: team name unique within its sport and category. */
    private function ensureUnique(array $data, ?int $ignoreId = null): void
    {
        $exists = Team::where('sport_id', $data['sport_id'])
            ->where('name', $data['name'])
            ->where('category', $data['category'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => ['A team with this name and category already exists in this sport.'],
            ]);
        }
    }

    private function dependencies(Team $team): array
    {
        return [
            'players' => $team->players()->count(),
            'matches' => $team->matches()->count(),
            // FR-12 / FR-14 also protect teams with training history (added in Deliverable 04).
            'training_sessions' => $team->trainingSessions()->count(),
        ];
    }

    private function describe(array $deps): string
    {
        $parts = [];
        foreach ($deps as $name => $count) {
            if ($count > 0) {
                $parts[] = $count.' '.str_replace('_', ' ', $name);
            }
        }

        return implode(' and ', $parts);
    }

    private function adminOnly(Request $request): void
    {
        if (! $request->user()->isAdmin()) {
            Access::deny('Only the club administrator can do this.');
        }
    }
}
