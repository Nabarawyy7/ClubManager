<?php

namespace App\Http\Controllers;

use App\Models\Sport;
use App\Models\SportIndicator;
use App\Support\Access;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * UC-05 Define Sport Indicators (FR-33). Every signed-in user can read them;
 * only the Admin adds, edits, deactivates or deletes them.
 */
class IndicatorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'sport_id' => ['nullable', 'integer'],
            'active' => ['nullable', 'boolean'],
        ]);

        $query = SportIndicator::query()
            ->with('sport:id,name')
            ->withCount('statistics')
            ->orderBy('sport_id')->orderBy('sort_order')->orderBy('name');

        if (! empty($filters['sport_id'])) {
            $query->where('sport_id', $filters['sport_id']);
        }
        if (array_key_exists('active', $filters) && $filters['active'] !== null) {
            $query->where('is_active', (bool) $filters['active']);
        }

        return response()->json([
            'data' => $query->get()->map(fn (SportIndicator $i) => $this->present($i))->values(),
            'can_manage' => Access::canManageIndicators($request->user()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->adminOnly($request);
        $this->trim($request, ['name', 'description']);

        $data = $request->validate([
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], $this->messages());

        $sport = Sport::findOrFail($data['sport_id']);
        if (! $sport->is_active) {
            throw ValidationException::withMessages(['sport_id' => ["{$sport->name} is deactivated. Reactivate it before adding indicators."]]);
        }
        $this->ensureUnique((int) $sport->id, $data['name']);

        // An empty display order (sent as null by the form) means "add at the end".
        $data['sort_order'] ??= min(999, (int) SportIndicator::where('sport_id', $sport->id)->max('sort_order') + 1);

        $indicator = DB::transaction(function () use ($data, $request, $sport) {
            $indicator = SportIndicator::create($data + ['is_active' => true]);
            Audit::log($request->user(), 'created', $indicator, "Added indicator \"{$indicator->name}\" to {$sport->name}.");

            return $indicator;
        });

        return response()->json([
            'data' => $this->present($indicator->load('sport:id,name')->loadCount('statistics')),
            'message' => "\"{$indicator->name}\" was added to {$sport->name}.",
        ], 201);
    }

    /** The sport can't change: statistics already recorded belong to that sport. */
    public function update(Request $request, SportIndicator $indicator): JsonResponse
    {
        $this->adminOnly($request);
        $this->trim($request, ['name', 'description']);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], $this->messages());

        $this->ensureUnique((int) $indicator->sport_id, $data['name'], $indicator->id);

        DB::transaction(function () use ($indicator, $data, $request) {
            $indicator->fill(array_filter($data, fn ($v) => $v !== null) + ['description' => $data['description'] ?? null]);
            $changes = Audit::diff($indicator);
            if ($changes === []) {
                return;
            }
            $indicator->save();
            Audit::log($request->user(), 'updated', $indicator, "Updated indicator \"{$indicator->name}\".", $changes);
        });

        return response()->json([
            'data' => $this->present($indicator->fresh()->load('sport:id,name')->loadCount('statistics')),
            'message' => "\"{$indicator->name}\" was updated.",
        ]);
    }

    public function deactivate(Request $request, SportIndicator $indicator): JsonResponse
    {
        return $this->setActive($request, $indicator, false);
    }

    public function activate(Request $request, SportIndicator $indicator): JsonResponse
    {
        return $this->setActive($request, $indicator, true);
    }

    /** FR-33 / FR-45: an indicator with recorded statistics can only be deactivated. */
    public function destroy(Request $request, SportIndicator $indicator): JsonResponse
    {
        $this->adminOnly($request);

        $used = $indicator->statistics()->count();
        if ($used > 0) {
            return response()->json([
                'message' => "\"{$indicator->name}\" can't be deleted because {$used} recorded statistic(s) use it. Deactivate it instead.",
                'dependencies' => ['statistics' => $used],
                'can_deactivate' => true,
            ], 409);
        }

        DB::transaction(function () use ($indicator, $request) {
            Audit::log($request->user(), 'deleted', $indicator, "Deleted indicator \"{$indicator->name}\".");
            $indicator->delete();
        });

        return response()->json(['message' => "\"{$indicator->name}\" was deleted."]);
    }

    private function setActive(Request $request, SportIndicator $indicator, bool $active): JsonResponse
    {
        $this->adminOnly($request);

        if ($indicator->is_active === $active) {
            return response()->json(['message' => "\"{$indicator->name}\" is already ".($active ? 'active' : 'deactivated').'.'], 422);
        }

        DB::transaction(function () use ($indicator, $active, $request) {
            $indicator->forceFill(['is_active' => $active])->save();
            Audit::log($request->user(), $active ? 'activated' : 'deactivated', $indicator, ($active ? 'Reactivated' : 'Deactivated')." indicator \"{$indicator->name}\".");
        });

        return response()->json([
            'data' => $this->present($indicator->fresh()->load('sport:id,name')->loadCount('statistics')),
            'message' => $active
                ? "\"{$indicator->name}\" is active again."
                : "\"{$indicator->name}\" was deactivated. It no longer appears on new statistics forms; recorded values are kept.",
        ]);
    }

    private function ensureUnique(int $sportId, string $name, ?int $ignoreId = null): void
    {
        $exists = SportIndicator::where('sport_id', $sportId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => ["This sport already has an indicator called \"{$name}\"."]]);
        }
    }

    private function present(SportIndicator $indicator): array
    {
        return [
            'id' => $indicator->id,
            'sport_id' => $indicator->sport_id,
            'sport' => $indicator->sport ? ['id' => $indicator->sport->id, 'name' => $indicator->sport->name] : null,
            'name' => $indicator->name,
            'description' => $indicator->description,
            'is_active' => $indicator->is_active,
            'sort_order' => $indicator->sort_order,
            'statistics_count' => (int) ($indicator->statistics_count ?? 0),
        ];
    }

    private function messages(): array
    {
        return [
            'sport_id.required' => 'Choose the sport this indicator belongs to.',
            'sport_id.exists' => 'The selected sport does not exist.',
            'name.required' => 'Enter the indicator name, for example Goals.',
            'name.max' => 'Keep the indicator name under 60 characters.',
            'sort_order.integer' => 'The display order must be a whole number.',
            'sort_order.min' => 'The display order cannot be negative.',
        ];
    }

    private function trim(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }
    }

    private function adminOnly(Request $request): void
    {
        if (! Access::canManageIndicators($request->user())) {
            Access::deny('Only the club administrator can manage sport indicators.');
        }
    }
}
