<?php

namespace Tests\Feature;

use App\Models\StaffMember;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** UC-06 Manage Coaches and Staff (FR-21, FR-22). */
class StaffRecordsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Heba Samy', 'email' => 'heba@club.test', 'phone' => '+20 100 111 2222',
            'role_title' => 'Physiotherapist', 'specialty' => 'Sports injuries', 'user_id' => null,
        ], $overrides);
    }

    public function test_admin_adds_edits_and_deactivates_a_record(): void
    {
        Sanctum::actingAs($this->admin);

        $id = $this->postJson('/api/staff-members', $this->payload())->assertCreated()->json('data.id');
        $this->putJson("/api/staff-members/{$id}", $this->payload(['role_title' => 'Head physiotherapist']))
            ->assertOk()->assertJsonPath('data.role_title', 'Head physiotherapist');
        $this->postJson("/api/staff-members/{$id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("/api/staff-members/{$id}/deactivate")->assertStatus(422);
        $this->postJson("/api/staff-members/{$id}/reactivate")->assertOk()->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'staff', 'auditable_id' => $id, 'action' => 'deactivated']);
    }

    public function test_name_email_and_role_are_required_and_email_is_unique(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/staff-members', $this->payload(['full_name' => '', 'email' => 'not-an-email', 'role_title' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['full_name', 'email', 'role_title']);

        $this->postJson('/api/staff-members', $this->payload())->assertCreated();
        $this->postJson('/api/staff-members', $this->payload(['email' => 'HEBA@club.test']))
            ->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_an_account_links_to_one_record_and_coach_teams_are_listed(): void
    {
        $coach = User::factory()->coach()->create();
        $team = Team::factory()->create(['name' => 'Football U17', 'category' => 'Boys U17']);
        $coach->teams()->attach($team->id);
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/staff-members', $this->payload(['user_id' => $coach->id]))->assertCreated();
        $this->postJson('/api/staff-members', $this->payload(['email' => 'x@club.test', 'user_id' => $coach->id]))
            ->assertStatus(422)->assertJsonValidationErrors(['user_id']);
        $this->postJson('/api/staff-members', $this->payload(['email' => 'y@club.test', 'user_id' => $this->admin->id]))
            ->assertStatus(422)->assertJsonValidationErrors(['user_id']);

        $this->getJson('/api/staff-members')->assertOk()->assertJsonPath('data.0.teams.0.label', 'Football U17 (Boys U17)');
    }

    public function test_record_linked_to_an_active_account_cannot_be_deleted(): void
    {
        $coach = User::factory()->coach()->create();
        $linked = StaffMember::create($this->payload(['user_id' => $coach->id]) + ['is_active' => true]);
        $free = StaffMember::create($this->payload(['email' => 'free@club.test']) + ['is_active' => true]);
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/staff-members/{$linked->id}")->assertStatus(409)->assertJsonPath('can_deactivate', true);
        $this->deleteJson("/api/staff-members/{$free->id}")->assertOk();
        $this->assertDatabaseMissing('staff_members', ['id' => $free->id]);

        $coach->update(['is_active' => false]);
        $this->deleteJson("/api/staff-members/{$linked->id}")->assertOk();
    }

    public function test_contact_details_are_hidden_without_the_staff_module(): void
    {
        StaffMember::create($this->payload() + ['is_active' => true]);

        Sanctum::actingAs(User::factory()->staff(['teams'])->create());
        $this->getJson('/api/staff-members')->assertOk()
            ->assertJsonPath('can_see_contacts', false)->assertJsonPath('data.0.email', null)->assertJsonPath('data.0.phone', null);
        $this->postJson('/api/staff-members', $this->payload(['email' => 'z@club.test']))->assertStatus(403);

        Sanctum::actingAs(User::factory()->staff(['staff'])->create());
        $this->getJson('/api/staff-members')->assertOk()->assertJsonPath('data.0.email', 'heba@club.test');

        Sanctum::actingAs(User::factory()->staff(['players'])->create());
        $this->getJson('/api/staff-members')->assertStatus(403);
        Sanctum::actingAs(User::factory()->coach()->create());
        $this->getJson('/api/staff-members')->assertStatus(403);
    }

    public function test_inactive_records_are_filtered(): void
    {
        StaffMember::create($this->payload() + ['is_active' => true]);
        StaffMember::create($this->payload(['full_name' => 'Old Coach', 'email' => 'old@club.test']) + ['is_active' => false]);
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/staff-members')->assertJsonCount(1, 'data');
        $this->getJson('/api/staff-members?status=inactive')->assertJsonCount(1, 'data')->assertJsonPath('data.0.full_name', 'Old Coach');
        $this->getJson('/api/staff-members?status=all')->assertJsonCount(2, 'data');
    }
}
