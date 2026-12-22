<?php

namespace Tests\Feature;

use App\Models\Player;
use App\Models\Sport;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Sports and teams supporting the core flows: FR-08 to FR-15, FR-45. */
class SportTeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adds_a_sport_and_name_must_be_unique(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/sports', ['name' => 'Football'])->assertCreated();
        $this->postJson('/api/sports', ['name' => 'Football'])->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_admin_renames_a_sport_and_the_name_stays_unique(): void
    {
        $sport = Sport::factory()->create(['name' => 'Squash']);
        Sport::factory()->create(['name' => 'Tennis']);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson("/api/sports/{$sport->id}", ['name' => ' Padel '])->assertOk()->assertJsonPath('data.name', 'Padel');
        $this->putJson("/api/sports/{$sport->id}", ['name' => 'Tennis'])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->putJson("/api/sports/{$sport->id}", ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_only_admin_manages_sports(): void
    {
        Sanctum::actingAs(User::factory()->staff()->create());
        $this->postJson('/api/sports', ['name' => 'Tennis'])->assertStatus(403);
    }

    public function test_sport_with_teams_cannot_be_deleted_but_can_be_deactivated(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $team = Team::factory()->create();

        $this->deleteJson("/api/sports/{$team->sport_id}")->assertStatus(409)->assertJsonPath('can_deactivate', true);
        $this->putJson("/api/sports/{$team->sport_id}", ['is_active' => false])->assertOk();
        $this->assertFalse(Sport::find($team->sport_id)->is_active);
    }

    public function test_team_name_is_unique_within_sport_and_category(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $sport = Sport::factory()->create();

        $payload = ['sport_id' => $sport->id, 'name' => 'Juniors', 'category' => 'U15'];
        $this->postJson('/api/teams', $payload)->assertCreated();
        $this->postJson('/api/teams', $payload)->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->postJson('/api/teams', ['category' => 'U17'] + $payload)->assertCreated();
    }

    public function test_team_with_players_cannot_be_deleted(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $team = Team::factory()->create();
        Player::factory()->forTeam($team)->create();

        $this->deleteJson("/api/teams/{$team->id}")->assertStatus(409)->assertJsonPath('dependencies.players', 1);
        $this->assertDatabaseHas('teams', ['id' => $team->id]);
    }

    public function test_team_sport_cannot_change_once_it_has_players(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $team = Team::factory()->create();
        Player::factory()->forTeam($team)->create();
        $otherSport = Sport::factory()->create();

        $this->putJson("/api/teams/{$team->id}", ['sport_id' => $otherSport->id, 'name' => $team->name, 'category' => $team->category])
            ->assertStatus(422)->assertJsonValidationErrors(['sport_id']);
    }

    public function test_assign_coach_rules(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $team = Team::factory()->create();
        $coach = User::factory()->coach()->create();
        $staff = User::factory()->staff()->create();

        $this->postJson("/api/teams/{$team->id}/coaches", ['user_id' => $coach->id])->assertOk();
        $this->postJson("/api/teams/{$team->id}/coaches", ['user_id' => $coach->id])->assertStatus(422);
        $this->postJson("/api/teams/{$team->id}/coaches", ['user_id' => $staff->id])->assertStatus(422);
        $this->deleteJson("/api/teams/{$team->id}/coaches/{$coach->id}")->assertOk();
    }

    public function test_coach_sees_only_assigned_teams_and_their_sports(): void
    {
        $mine = Team::factory()->create();
        Team::factory()->create();
        $coach = User::factory()->coach()->create();
        $coach->teams()->attach($mine->id);
        Sanctum::actingAs($coach);

        $this->getJson('/api/teams')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson('/api/sports')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_dashboard_counts_are_scoped_for_a_coach(): void
    {
        $mine = Team::factory()->create();
        $other = Team::factory()->create();
        Player::factory()->forTeam($mine)->count(2)->create();
        Player::factory()->forTeam($other)->count(5)->create();
        $coach = User::factory()->coach()->create();
        $coach->teams()->attach($mine->id);

        Sanctum::actingAs($coach);
        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('counts.teams', 1)
            ->assertJsonPath('counts.players', 2);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('counts.players', 7);
    }
}
