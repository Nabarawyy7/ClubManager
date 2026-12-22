<?php

namespace App\Http\Controllers;

use App\Models\StaffMember;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * UC-06 Manage Coaches and Staff (FR-21, FR-22).
 *
 * A staff record holds a person's name, contact details and role or specialty, and can be
 * linked to a Coach or Staff user account. Assigned teams come from the linked account's
 * coach assignments (FR-13). Contact details are hidden from users without the staff module.
 */
class StaffMemberController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! Access::canViewStaffDirectory($user)) {
            Access::deny('You do not have access to the coach and staff directory.');
        }

        $f = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $f['status'] ?? 'active';
        $contacts = Access::canSeeStaffContacts($user);

        $query = StaffMember::query()
            ->with(['user:id,name,email,role,is_active', 'user.teams:teams.id,teams.name,teams.category'])
            ->orderBy('full_name');
        if ($status !== 'all') {
            $query->where('is_active', $status === 'active');
        }
        if (! empty($f['search'])) {
            $term = '%'.$f['search'].'%';
            $query->where(function ($q) use ($term, $contacts) {
                $q->where('full_name', 'like', $term)->orWhere('role_title', 'like', $term)->orWhere('specialty', 'like', $term);
                if ($contacts) {
                    $q->orWhere('email', 'like', $term);
                }
            });
        }

        $manage = Access::canManageStaff($user);

        return response()->json([
            'data' => $query->get()->map(fn (StaffMember $s) => $this->present($s, $contacts))->values(),
            'can_manage' => $manage,
            'can_see_contacts' => $contacts,
            // Accounts that can be linked: Coach and Staff accounts not linked to another record.
            'linkable_users' => $manage ? $this->linkableUsers() : [],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->manageOnly($request);
        $data = $this->validated($request);

        $member = DB::transaction(function () use ($data, $request) {
            $member = StaffMember::create($data + [
                'is_active' => true,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            Audit::log($request->user(), 'created', $member, "Added the staff record for {$member->full_name} ({$member->role_title}).");

            return $member;
        });

        return response()->json([
            'data' => $this->present($member->load('user.teams'), true),
            'message' => "{$member->full_name} was added to the staff records.",
        ], 201);
    }

    public function update(Request $request, StaffMember $staffMember): JsonResponse
    {
        $this->manageOnly($request);
        $data = $this->validated($request, $staffMember);

        $staffMember->fill($data);
        $changes = Audit::diff($staffMember);
        if ($changes === []) {
            return response()->json(['data' => $this->present($staffMember->load('user.teams'), true), 'message' => 'Nothing changed.']);
        }

        DB::transaction(function () use ($staffMember, $request, $changes) {
            $staffMember->updated_by = $request->user()->id;
            $staffMember->save();
            Audit::log($request->user(), 'updated', $staffMember, "Updated the staff record for {$staffMember->full_name}.", $changes);
        });

        return response()->json([
            'data' => $this->present($staffMember->fresh()->load('user.teams'), true),
            'message' => "The record for {$staffMember->full_name} was updated.",
        ]);
    }

    public function deactivate(Request $request, StaffMember $staffMember): JsonResponse
    {
        return $this->setActive($request, $staffMember, false);
    }

    public function reactivate(Request $request, StaffMember $staffMember): JsonResponse
    {
        return $this->setActive($request, $staffMember, true);
    }

    /** FR-21: a record linked to an active account cannot be deleted, only deactivated. */
    public function destroy(Request $request, StaffMember $staffMember): JsonResponse
    {
        $this->manageOnly($request);
        $staffMember->load('user');

        if ($staffMember->user && $staffMember->user->is_active) {
            return response()->json([
                'message' => "{$staffMember->full_name} is linked to the active account {$staffMember->user->email}. Deactivate the record instead, or deactivate the account first.",
                'can_deactivate' => $staffMember->is_active,
            ], 409);
        }

        DB::transaction(function () use ($staffMember, $request) {
            Audit::log($request->user(), 'deleted', $staffMember, "Deleted the staff record for {$staffMember->full_name}.");
            $staffMember->delete();
        });

        return response()->json(['message' => "The record for {$staffMember->full_name} was deleted."]);
    }

    private function setActive(Request $request, StaffMember $member, bool $active): JsonResponse
    {
        $this->manageOnly($request);
        if ($member->is_active === $active) {
            throw ValidationException::withMessages(['status' => [$active ? 'This record is already active.' : 'This record is already inactive.']]);
        }

        DB::transaction(function () use ($member, $request, $active) {
            $member->update(['is_active' => $active, 'updated_by' => $request->user()->id]);
            Audit::log(
                $request->user(),
                $active ? 'reactivated' : 'deactivated',
                $member,
                ($active ? 'Reactivated' : 'Deactivated')." the staff record for {$member->full_name}."
            );
        });

        return response()->json([
            'data' => $this->present($member->fresh()->load('user.teams'), true),
            'message' => $active ? "{$member->full_name} is active again." : "{$member->full_name} was deactivated. The record stays in history.",
        ]);
    }

    private function validated(Request $request, ?StaffMember $member = null): array
    {
        foreach (['full_name', 'email', 'phone', 'role_title', 'specialty'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower($request->input('email'))]);
        }

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('staff_members', 'email')->ignore($member?->id)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{6,30}$/'],
            'role_title' => ['required', 'string', 'max:80'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'user_id' => ['nullable', 'integer', 'exists:users,id', Rule::unique('staff_members', 'user_id')->ignore($member?->id)],
        ], [
            'full_name.required' => 'Enter the full name.',
            'email.required' => 'Enter an email address.',
            'email.email' => 'Enter a valid email address.',
            'email.unique' => 'Another staff record already uses this email.',
            'phone.regex' => 'Enter a valid phone number (digits, spaces, + - and brackets).',
            'role_title.required' => 'Enter the role, for example Head coach or Physiotherapist.',
            'user_id.exists' => 'The selected account does not exist.',
            'user_id.unique' => 'This account is already linked to another staff record.',
        ]);

        if (! empty($data['user_id'])) {
            $linked = User::find($data['user_id']);
            if ($linked->isAdmin()) {
                throw ValidationException::withMessages(['user_id' => ['Link a Coach or Staff account, not an Admin account.']]);
            }
        } else {
            $data['user_id'] = null;
        }

        return $data;
    }

    private function present(StaffMember $s, bool $contacts): array
    {
        $teams = $s->user && $s->user->isCoach()
            ? $s->user->teams->map(fn ($t) => ['id' => $t->id, 'label' => $t->label()])->values()
            : collect();

        return [
            'id' => $s->id,
            'full_name' => $s->full_name,
            'role_title' => $s->role_title,
            'specialty' => $s->specialty,
            'is_active' => (bool) $s->is_active,
            'email' => $contacts ? $s->email : null,
            'phone' => $contacts ? $s->phone : null,
            'user' => $s->user ? [
                'id' => $s->user->id,
                'name' => $s->user->name,
                'role' => $s->user->role,
                'is_active' => (bool) $s->user->is_active,
                'email' => $contacts ? $s->user->email : null,
            ] : null,
            'user_id' => $contacts ? $s->user_id : null,
            'teams' => $teams,
        ];
    }

    private function linkableUsers(): array
    {
        $taken = StaffMember::whereNotNull('user_id')->pluck('user_id')->all();

        return User::query()->whereIn('role', ['coach', 'staff'])->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'is_active'])
            ->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role,
                'is_active' => (bool) $u->is_active, 'linked' => in_array($u->id, $taken, true),
            ])->values()->all();
    }

    private function manageOnly(Request $request): void
    {
        if (! Access::canManageStaff($request->user())) {
            Access::deny('Only the administrator can change coach and staff records.');
        }
    }
}
