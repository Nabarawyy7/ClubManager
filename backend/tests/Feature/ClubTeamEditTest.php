<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Sport;
use App\Models\Team;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** FR-07 club information and FR-12 / FR-14 team editing rules. Added in Deliverable 04. */
class ClubTeamEditTest extends TestCase
{
    use RefreshDatabase;

    private function clubPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'EUI Sports Club',
            'address' => 'Cairo',
            'phone' => '+20 2 1234 5678',
            'email' => 'info@club.test',
            'website' => 'https://club.test',
            'founded_year' => 2019,
        ], $overrides);
    }

    public function test_every_signed_in_user_can_view_the_club(): void
    {
        Club::create(['name' => 'EUI Sports Club']);
        Sanctum::actingAs(User::factory()->staff([])->create());

        $this->getJson('/api/club')->assertOk()->assertJsonPath('data.name', 'EUI Sports Club');
    }

    public function test_club_record_is_created_on_first_use(): void
    {
        Sanctum::actingAs(User::factory()->coach()->create());

        $this->getJson('/api/club')->assertOk()->assertJsonPath('data.name', config('clubmanager.default_club_name'));
        $this->assertDatabaseCount('clubs', 1);
    }

    public function test_admin_edits_the_club_and_the_change_is_logged(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson('/api/club', $this->clubPayload())->assertOk()->assertJsonPath('data.founded_year', 2019);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'club', 'action' => 'updated']);
    }

    public function test_only_admin_edits_the_club(): void
    {
        Sanctum::actingAs(User::factory()->staff(['players', 'teams', 'matches', 'training'])->create());
        $this->putJson('/api/club', $this->clubPayload())->assertStatus(403);
    }

    public function test_club_name_is_required_and_contact_formats_are_checked(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson('/api/club', $this->clubPayload([
            'name' => '', 'phone' => 'call me', 'email' => 'not-an-email',
            'website' => 'club', 'founded_year' => now()->year + 1,
        ]))->assertStatus(422)->assertJsonValidationErrors(['name', 'phone', 'email', 'website', 'founded_year']);

        $this->assertDatabaseMissing('clubs', ['email' => 'not-an-email']);
    }

    public function test_staff_with_teams_module_edits_team_details(): void
    {
        $team = Team::factory()->create(['name' => 'Juniors', 'category' => 'U15']);
        Sanctum::actingAs(User::factory()->staff(['teams'])->create());

        $this->putJson("/api/teams/{$team->id}", ['sport_id' => $team->sport_id, 'name' => 'Juniors A', 'category' => 'Boys U15'])
            ->assertOk()->assertJsonPath('data.name', 'Juniors A');
    }

    public function test_team_sport_cannot_change_once_it_has_training_sessions(): void
    {
        $team = Team::factory()->create();
        TrainingSession::factory()->forTeam($team)->create();
        $otherSport = Sport::factory()->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson("/api/teams/{$team->id}", ['sport_id' => $otherSport->id, 'name' => $team->name, 'category' => $team->category])
            ->assertStatus(422)->assertJsonValidationErrors(['sport_id']);
    }

    public function test_team_with_training_history_cannot_be_deleted(): void
    {
        $team = Team::factory()->create();
        TrainingSession::factory()->forTeam($team)->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->deleteJson("/api/teams/{$team->id}")
            ->assertStatus(409)
            ->assertJsonPath('can_deactivate', true)
            ->assertJsonPath('dependencies.training_sessions', 1);
        $this->assertDatabaseHas('teams', ['id' => $team->id]);
    }
}
