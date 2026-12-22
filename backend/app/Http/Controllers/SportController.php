<?php

namespace App\Http\Controllers;

use App\Models\Sport;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sports departments (FR-08, FR-09, FR-10).
 */
class SportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = Access::teamScope($user);

        $query = Sport::query()
            ->withCount(['teams' => function ($q) use ($scope) {
                $q->where('is_active', true);
                if ($scope !== null) {
                    $q->whereIn('id', $scope);
                }
            }])
            ->orderBy('name');

        if (! $user->isAdmin()) {
            $query->where('is_active', true);
        }

        // FR-10: Coaches see only sports that contain their assigned teams.
        if ($scope !== null) {
            $query->whereHas('teams', fn ($q) => $q->whereIn('id', $scope));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:sports,name'],
        ], [
            'name.required' => 'Enter the sport name.',
            'name.unique' => 'A sport with this name already exists.',
        ]);

        $sport = Sport::create(['name' => trim($data['name']), 'is_active' => true]);

        return response()->json(['data' => $sport, 'message' => "{$sport->name} was added."], 201);
    }

    public function update(Request $request, Sport $sport): JsonResponse
    {
        $this->adminOnly($request);

        if (is_string($request->input('name'))) {
            $request->merge(['name' => trim($request->input('name'))]);
        }
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('sports', 'name')->ignore($sport->id)],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'Enter the sport name.',
            'name.unique' => 'A sport with this name already exists.',
        ]);

        $sport->update($data);

        return response()->json(['data' => $sport->fresh(), 'message' => "{$sport->name} was updated."]);
    }

    /** FR-09 / FR-45: a sport with teams cannot be deleted; offer deactivation. */
    public function destroy(Request $request, Sport $sport): JsonResponse
    {
        $this->adminOnly($request);

        $teamCount = $sport->teams()->count();
        if ($teamCount > 0) {
            return response()->json([
                'message' => "{$sport->name} has {$teamCount} team(s), so it can't be deleted. Deactivate it instead.",
                'dependencies' => ['teams' => $teamCount],
                'can_deactivate' => true,
            ], 409);
        }

        $sport->delete();

        return response()->json(['message' => "{$sport->name} was deleted."]);
    }

    private function adminOnly(Request $request): void
    {
        if (! $request->user()->isAdmin()) {
            Access::deny('Only the club administrator can manage sports departments.');
        }
    }
}
