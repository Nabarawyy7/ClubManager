<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Access;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * UC-03 Manage Accounts and Roles (FR-03, FR-04). Admin only.
 */
class UserController extends Controller
{
    /** List accounts, filterable by role and status, searchable by name or email. */
    public function index(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        $filters = $request->validate([
            'role' => ['nullable', Rule::in(config('clubmanager.roles'))],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = User::query()->with('teams:teams.id,teams.name,teams.category')->orderBy('name');

        if (! empty($filters['role'])) {
            $query->where('role', $filters['role']);
        }
        if (! empty($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term));
        }

        return response()->json([
            'data' => $query->get()->map(fn (User $u) => $this->present($u))->values(),
            'modules' => config('clubmanager.staff_modules'),
        ]);
    }

    /** FR-03: create an account with name, email, initial password and role. */
    public function store(Request $request): JsonResponse
    {
        $this->adminOnly($request);

        $data = $this->validateUser($request);

        $user = DB::transaction(function () use ($data, $request) {
            $user = User::create($data + ['is_active' => true]);
            Audit::log($request->user(), 'created', $user, "Created the {$user->role} account for {$user->name} ({$user->email}).");

            return $user;
        });

        return response()->json([
            'data' => $this->present($user),
            'message' => "The account for {$user->name} was created.",
        ], 201);
    }

    /** FR-03 / FR-04: edit details, role and Staff modules, or set a new password. */
    public function update(Request $request, User $user): JsonResponse
    {
        $this->adminOnly($request);

        $data = $this->validateUser($request, $user);
        $roleChanged = $data['role'] !== $user->role;

        // FR-04: the last active Admin cannot lose the Admin role.
        if ($roleChanged && $user->isAdmin() && $user->is_active && $this->activeAdminCount() <= 1) {
            throw ValidationException::withMessages([
                'role' => ["{$user->name} is the only active administrator, so the Admin role can't be removed. Make another account an Admin first."],
            ]);
        }

        // Coach assignments only make sense for coaches (FR-13).
        if ($roleChanged && $user->isCoach() && ($teams = $user->teams()->count()) > 0) {
            throw ValidationException::withMessages([
                'role' => ["{$user->name} still coaches {$teams} team(s). Remove them from those teams before changing the role."],
            ]);
        }

        $passwordReset = ! empty($data['password']);
        if (! $passwordReset) {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data, $request, $passwordReset) {
            $user->fill($data);
            $changes = Audit::diff($user);
            unset($changes['password']); // never store password hashes in the history
            if ($changes === [] && ! $passwordReset) {
                return;
            }
            $user->save();

            // A new password ends the user's other sessions.
            if ($passwordReset && $user->id !== $request->user()->id) {
                $user->tokens()->delete();
            }

            $parts = array_keys($changes);
            if ($passwordReset) {
                $parts[] = 'password';
            }
            Audit::log($request->user(), 'updated', $user, "Updated {$user->name}'s account: ".implode(', ', $parts).'.', $changes ?: null);
        });

        return response()->json([
            'data' => $this->present($user->fresh()),
            'message' => "{$user->name}'s account was updated.",
        ]);
    }

    /** FR-03: deactivated users can't sign in, but their records are kept. */
    public function deactivate(Request $request, User $user): JsonResponse
    {
        $this->adminOnly($request);

        // Also guarantees there is always at least one active Admin (FR-04).
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => "You can't deactivate your own account."], 422);
        }
        if (! $user->is_active) {
            return response()->json(['message' => "{$user->name}'s account is already deactivated."], 422);
        }

        DB::transaction(function () use ($user, $request) {
            $user->forceFill(['is_active' => false])->save();
            $user->tokens()->delete(); // signs the user out everywhere at once
            Audit::log($request->user(), 'deactivated', $user, "Deactivated {$user->name}'s account.");
        });

        return response()->json([
            'data' => $this->present($user->fresh()),
            'message' => "{$user->name}'s account was deactivated. Their records are kept.",
        ]);
    }

    public function reactivate(Request $request, User $user): JsonResponse
    {
        $this->adminOnly($request);

        if ($user->is_active) {
            return response()->json(['message' => "{$user->name}'s account is already active."], 422);
        }

        DB::transaction(function () use ($user, $request) {
            $user->forceFill(['is_active' => true, 'failed_login_attempts' => 0, 'locked_until' => null])->save();
            Audit::log($request->user(), 'reactivated', $user, "Reactivated {$user->name}'s account.");
        });

        return response()->json([
            'data' => $this->present($user->fresh()),
            'message' => "{$user->name}'s account was reactivated.",
        ]);
    }

    /** Lift a brute-force lock (NFR-17) before the 15 minutes are over. */
    public function unlock(Request $request, User $user): JsonResponse
    {
        $this->adminOnly($request);

        if (! $user->isLocked()) {
            return response()->json(['message' => "{$user->name}'s account is not locked."], 422);
        }

        DB::transaction(function () use ($user, $request) {
            $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
            Audit::log($request->user(), 'unlocked', $user, "Unlocked {$user->name}'s account.");
        });

        return response()->json([
            'data' => $this->present($user->fresh()),
            'message' => "{$user->name}'s account was unlocked.",
        ]);
    }

    /** UC-14 for accounts: FR-03 fields, NFR-16 password rule, FR-04 modules. */
    private function validateUser(Request $request, ?User $user = null): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        if (is_string($request->input('name'))) {
            $request->merge(['name' => trim($request->input('name'))]);
        }

        $password = Password::min(config('clubmanager.password_min_length'))->letters()->numbers();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user === null ? 'required' : 'nullable', 'string', 'max:255', $password],
            'role' => ['required', Rule::in(config('clubmanager.roles'))],
            'modules' => ['nullable', 'array'],
            'modules.*' => ['string', 'distinct', Rule::in(config('clubmanager.staff_modules'))],
        ], [
            'name.required' => 'Enter the person\'s name.',
            'email.required' => 'Enter an email address.',
            'email.email' => 'Enter a valid email address, for example name@club.com.',
            'email.unique' => 'Another account already uses this email address.',
            'password.required' => 'Enter an initial password.',
            'role.required' => 'Choose a role.',
            'role.in' => 'The role must be Admin, Coach or Staff.',
            'modules.*.in' => 'Unknown module. Choose from players, teams, matches, training and staff.',
        ]);

        // FR-04: modules only apply to Staff; Admin and Coach access comes from the role.
        $data['modules'] = $data['role'] === 'staff' ? array_values($data['modules'] ?? []) : null;

        return $data;
    }

    private function activeAdminCount(): int
    {
        return User::where('role', 'admin')->where('is_active', true)->count();
    }

    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'modules' => $user->modules ?? [],
            'is_active' => $user->is_active,
            'is_locked' => $user->isLocked(),
            'teams' => $user->isCoach()
                ? $user->teams->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'category' => $t->category])->values()
                : [],
            'created_at' => $user->created_at,
        ];
    }

    private function adminOnly(Request $request): void
    {
        if (! $request->user()->isAdmin()) {
            Access::deny('Only the club administrator can manage user accounts.');
        }
    }
}
