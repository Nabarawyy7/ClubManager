<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** UC-03 Manage Accounts and Roles: FR-03, FR-04, NFR-16, NFR-21. Added in Deliverable 04. */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function validAccount(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Laila Mahmoud',
            'email' => 'laila@club.test',
            'password' => 'Welcome2026',
            'role' => 'staff',
            'modules' => ['players', 'training'],
        ], $overrides);
    }

    public function test_only_admin_can_list_or_create_accounts(): void
    {
        foreach ([User::factory()->coach()->create(), User::factory()->staff()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/users')->assertStatus(403);
            $this->postJson('/api/users', $this->validAccount())->assertStatus(403);
        }
    }

    public function test_admin_creates_a_staff_account_with_modules_and_hashed_password(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/users', $this->validAccount(['email' => '  Laila@Club.TEST ']))
            ->assertCreated()
            ->assertJsonPath('data.email', 'laila@club.test')
            ->assertJsonPath('data.modules', ['players', 'training']);

        $user = User::where('email', 'laila@club.test')->first();
        $this->assertNotSame('Welcome2026', $user->password);
        $this->assertTrue(Hash::check('Welcome2026', $user->password)); // NFR-16
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'user', 'auditable_id' => $user->id, 'action' => 'created']);
    }

    public function test_new_account_can_sign_in_with_its_initial_password(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/users', $this->validAccount())->assertCreated();

        $this->postJson('/api/login', ['email' => 'laila@club.test', 'password' => 'Welcome2026'])
            ->assertOk()
            ->assertJsonPath('user.modules', ['players', 'training']);
    }

    public function test_required_fields_unique_email_and_password_rule(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@club.test']);
        Sanctum::actingAs($admin);

        $this->postJson('/api/users', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password', 'role']);

        $this->postJson('/api/users', $this->validAccount(['email' => 'ADMIN@club.test']))
            ->assertStatus(422)->assertJsonValidationErrors(['email']);

        foreach (['short1', 'onlyletters', '1234567890'] as $weak) {
            $this->postJson('/api/users', $this->validAccount(['password' => $weak]))
                ->assertStatus(422)->assertJsonValidationErrors(['password']);
        }

        $this->postJson('/api/users', $this->validAccount(['role' => 'owner']))
            ->assertStatus(422)->assertJsonValidationErrors(['role']);
        $this->postJson('/api/users', $this->validAccount(['modules' => ['finance']]))
            ->assertStatus(422)->assertJsonValidationErrors(['modules.0']);

        $this->assertDatabaseMissing('users', ['email' => 'laila@club.test']);
    }

    public function test_modules_are_only_kept_for_staff(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/users', $this->validAccount(['role' => 'coach', 'modules' => ['players']]))
            ->assertCreated()
            ->assertJsonPath('data.modules', []);
    }

    public function test_changing_staff_modules_changes_access_at_once(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff(['players'])->create();

        Sanctum::actingAs($staff);
        $this->getJson('/api/matches')->assertStatus(403);

        Sanctum::actingAs($admin);
        $this->putJson("/api/users/{$staff->id}", [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'staff', 'modules' => ['players', 'matches'],
        ])->assertOk();

        Sanctum::actingAs($staff->fresh());
        $this->getJson('/api/matches')->assertOk();
    }

    public function test_the_last_active_admin_cannot_lose_the_admin_role(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->putJson("/api/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'coach'])
            ->assertStatus(422)->assertJsonValidationErrors(['role']);
        $this->assertTrue($admin->fresh()->isAdmin());

        // With a second active Admin, the change is allowed.
        User::factory()->admin()->create();
        $this->putJson("/api/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'coach'])
            ->assertOk();
    }

    public function test_a_coach_with_teams_cannot_change_role(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $coach = User::factory()->coach()->create();
        Team::factory()->create()->coaches()->attach($coach->id);

        $this->putJson("/api/users/{$coach->id}", ['name' => $coach->name, 'email' => $coach->email, 'role' => 'staff'])
            ->assertStatus(422)->assertJsonValidationErrors(['role']);
    }

    public function test_deactivated_user_cannot_sign_in_and_is_signed_out_but_records_are_kept(): void
    {
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->create(['email' => 'coach@club.test']);
        $token = $coach->createToken('test')->plainTextToken;

        Sanctum::actingAs($admin);
        $this->postJson("/api/users/{$coach->id}/deactivate")->assertOk();

        $this->assertDatabaseHas('users', ['id' => $coach->id, 'is_active' => false]);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertStatus(401);
        $this->postJson('/api/login', ['email' => 'coach@club.test', 'password' => 'Password123'])
            ->assertStatus(422)->assertJsonPath('message', 'Invalid email or password.');
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->postJson("/api/users/{$admin->id}/deactivate")->assertStatus(422);
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_reactivated_user_can_sign_in_again(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $user = User::factory()->inactive()->create(['email' => 'back@club.test']);

        $this->postJson("/api/users/{$user->id}/reactivate")->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => 'back@club.test', 'password' => 'Password123'])->assertOk();
    }

    public function test_admin_resets_a_password_and_old_sessions_end(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create(['email' => 'staff@club.test']);
        $staff->createToken('old');

        Sanctum::actingAs($admin);
        $this->putJson("/api/users/{$staff->id}", [
            'name' => $staff->name, 'email' => $staff->email, 'role' => 'staff',
            'modules' => $staff->modules, 'password' => 'NewPass2026',
        ])->assertOk();

        $this->assertSame(0, $staff->tokens()->count());
        $this->assertTrue(Hash::check('NewPass2026', $staff->fresh()->password));
    }

    public function test_admin_unlocks_a_locked_account(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $user = User::factory()->coach()->create(['locked_until' => now()->addMinutes(10)]);

        $this->postJson("/api/users/{$user->id}/unlock")->assertOk();
        $this->assertFalse($user->fresh()->isLocked());
        $this->postJson("/api/users/{$user->id}/unlock")->assertStatus(422);
    }

    public function test_list_filters_by_role_status_and_search(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create(['name' => 'Admin']));
        User::factory()->coach()->create(['name' => 'Coach Karim']);
        User::factory()->coach()->inactive()->create(['name' => 'Coach Old']);
        User::factory()->staff()->create(['name' => 'Staff Mona']);

        $this->getJson('/api/users?role=coach')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/users?role=coach&status=active')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Coach Karim');
        $this->getJson('/api/users?search=mona')->assertJsonCount(1, 'data');
    }

    public function test_password_hash_is_never_returned_or_logged(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $response = $this->postJson('/api/users', $this->validAccount())->assertCreated();

        $this->assertArrayNotHasKey('password', $response->json('data'));
        $user = User::where('email', 'laila@club.test')->first();

        $this->putJson("/api/users/{$user->id}", $this->validAccount(['password' => 'Another2026']))->assertOk();
        $log = AuditLog::where('auditable_type', 'user')->where('action', 'updated')->first();
        $this->assertStringContainsString('password', $log->summary);
        $this->assertArrayNotHasKey('password', $log->changes ?? []);
    }
}
