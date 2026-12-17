<?php

namespace Tests\Feature;

use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** UC-12 Update Player Availability: FR-37, FR-39, FR-06, NFR-21. Added in Deliverable 04. */
class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function coachOf(Team $team): User
    {
        $coach = User::factory()->coach()->create();
        $team->coaches()->attach($coach->id);

        return $coach;
    }

    public function test_coach_sets_injured_with_note_and_return_date(): void
    {
        $team = Team::factory()->create();
        $player = Player::factory()->forTeam($team)->create();
        Sanctum::actingAs($this->coachOf($team));

        $return = now()->addDays(10)->toDateString();
        $this->putJson("/api/players/{$player->id}/availability", [
            'availability_status' => 'Injured',
            'availability_note' => '  Ankle injury  ',
            'expected_return_date' => $return,
        ])->assertOk()
            ->assertJsonPath('data.availability_status', 'Injured')
            ->assertJsonPath('data.availability_note', 'Ankle injury')
            ->assertJsonPath('data.expected_return_date', $return);

        $this->assertNotNull($player->fresh()->availability_updated_at);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'player', 'auditable_id' => $player->id, 'action' => 'availability']);
    }

    public function test_status_is_required_and_must_be_known(): void
    {
        $player = Player::factory()->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson("/api/players/{$player->id}/availability", [])
            ->assertStatus(422)->assertJsonValidationErrors(['availability_status']);
        $this->putJson("/api/players/{$player->id}/availability", ['availability_status' => 'Sick'])
            ->assertStatus(422)->assertJsonValidationErrors(['availability_status']);
    }

    public function test_return_date_cannot_be_before_the_update(): void
    {
        $player = Player::factory()->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson("/api/players/{$player->id}/availability", [
            'availability_status' => 'Injured',
            'expected_return_date' => now()->subDay()->toDateString(),
        ])->assertStatus(422)->assertJsonValidationErrors(['expected_return_date']);

        $this->assertSame('Available', $player->fresh()->availability_status);
    }

    public function test_setting_available_clears_the_note_and_return_date(): void
    {
        $player = Player::factory()->create([
            'availability_status' => 'Injured',
            'availability_note' => 'Knee',
            'expected_return_date' => now()->addWeek()->toDateString(),
        ]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson("/api/players/{$player->id}/availability", [
            'availability_status' => 'Available',
            'availability_note' => 'should be ignored',
        ])->assertOk();

        $player->refresh();
        $this->assertNull($player->availability_note);
        $this->assertNull($player->expected_return_date);
    }

    public function test_coach_cannot_update_a_player_of_another_team(): void
    {
        $player = Player::factory()->create();
        Sanctum::actingAs($this->coachOf(Team::factory()->create()));

        $this->putJson("/api/players/{$player->id}/availability", ['availability_status' => 'Injured'])->assertStatus(403);
    }

    public function test_staff_needs_the_players_module(): void
    {
        $player = Player::factory()->create();

        Sanctum::actingAs(User::factory()->staff(['matches'])->create());
        $this->putJson("/api/players/{$player->id}/availability", ['availability_status' => 'Injured'])->assertStatus(403);

        Sanctum::actingAs(User::factory()->staff(['players'])->create());
        $this->putJson("/api/players/{$player->id}/availability", ['availability_status' => 'Injured'])->assertOk();
    }

    public function test_archived_players_cannot_be_updated(): void
    {
        $player = Player::factory()->create(['is_archived' => true]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson("/api/players/{$player->id}/availability", ['availability_status' => 'Injured'])->assertStatus(422);
    }

    public function test_unavailable_list_shows_only_not_available_and_active_players(): void
    {
        $team = Team::factory()->create();
        Player::factory()->forTeam($team)->create(['full_name' => 'Fit Player']);
        Player::factory()->forTeam($team)->create(['full_name' => 'Hurt Player', 'availability_status' => 'Injured']);
        Player::factory()->forTeam($team)->create(['full_name' => 'Banned Player', 'availability_status' => 'Suspended']);
        Player::factory()->forTeam($team)->create(['availability_status' => 'Injured', 'is_archived' => true]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/players/unavailable')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('counts.Injured', 1)
            ->assertJsonPath('counts.Suspended', 1);

        $this->getJson('/api/players/unavailable?availability_status=Suspended')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.full_name', 'Banned Player');
    }

    public function test_unavailable_list_filters_by_sport_and_team_and_is_scoped_for_coaches(): void
    {
        $mine = Team::factory()->create();
        $other = Team::factory()->create();
        Player::factory()->forTeam($mine)->create(['availability_status' => 'Injured']);
        Player::factory()->forTeam($other)->create(['availability_status' => 'Injured']);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson("/api/players/unavailable?team_id={$other->id}")->assertJsonCount(1, 'data');
        $this->getJson("/api/players/unavailable?sport_id={$mine->sport_id}")->assertJsonCount(1, 'data');

        Sanctum::actingAs($this->coachOf($mine));
        $this->getJson('/api/players/unavailable')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.team_id', $mine->id);
    }

    public function test_overdue_return_dates_are_flagged(): void
    {
        Player::factory()->create([
            'availability_status' => 'Injured',
            'expected_return_date' => now()->subDays(2)->toDateString(),
        ]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/players/unavailable')->assertJsonPath('data.0.return_overdue', true);
    }

    public function test_staff_without_players_module_cannot_see_the_list(): void
    {
        Sanctum::actingAs(User::factory()->staff(['matches'])->create());
        $this->getJson('/api/players/unavailable')->assertStatus(403);
    }

    public function test_changing_to_available_in_the_profile_form_also_clears_details(): void
    {
        $player = Player::factory()->create([
            'availability_status' => 'Injured',
            'availability_note' => 'Knee',
            'expected_return_date' => now()->addWeek()->toDateString(),
        ]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->putJson("/api/players/{$player->id}", [
            'full_name' => $player->full_name,
            'player_code' => $player->player_code,
            'date_of_birth' => $player->date_of_birth,
            'sport_id' => $player->sport_id,
            'team_id' => $player->team_id,
            'availability_status' => 'Available',
        ])->assertOk();

        $this->assertNull($player->fresh()->availability_note);
    }
}
