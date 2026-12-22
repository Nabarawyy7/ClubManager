<?php

namespace Tests\Feature;

use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Match scheduling (FR-28, FR-29, FR-31) and UC-11 Record Match Result (FR-30, FR-32, FR-38). */
class MatchResultTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;
    private Team $otherTeam;
    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = Team::factory()->create();
        $this->otherTeam = Team::factory()->create();
        $this->coach = User::factory()->coach()->create();
        $this->coach->teams()->attach($this->team->id);
    }

    private function schedulePayload(array $overrides = []): array
    {
        return array_merge([
            'sport_id' => $this->team->sport_id,
            'team_id' => $this->team->id,
            'opponent_name' => 'Al Ahly',
            'match_date' => now()->addDays(3)->toDateString(),
            'match_time' => '18:00',
            'venue' => null,
            'home_away' => 'home',
        ], $overrides);
    }

    public function test_coach_schedules_a_match_for_own_team(): void
    {
        Sanctum::actingAs($this->coach);

        $this->postJson('/api/matches', $this->schedulePayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'Scheduled');
    }

    public function test_team_cannot_have_two_matches_at_the_same_date_and_time(): void
    {
        Sanctum::actingAs($this->coach);
        $this->postJson('/api/matches', $this->schedulePayload())->assertCreated();

        $this->postJson('/api/matches', $this->schedulePayload(['opponent_name' => 'Zamalek']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['match_time']);
    }

    public function test_team_must_belong_to_selected_sport(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/matches', $this->schedulePayload(['sport_id' => $this->otherTeam->sport_id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['team_id']);
    }

    public function test_coach_cannot_schedule_or_see_another_coachs_team(): void
    {
        Sanctum::actingAs($this->coach);
        $this->postJson('/api/matches', $this->schedulePayload([
            'sport_id' => $this->otherTeam->sport_id, 'team_id' => $this->otherTeam->id,
        ]))->assertStatus(403);

        $foreign = GameMatch::factory()->forTeam($this->otherTeam)->create();
        $this->getJson("/api/matches/{$foreign->id}")->assertStatus(403);
        $this->getJson('/api/matches')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_coach_records_result_and_match_becomes_completed(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create(['match_date' => now()->subDay()->toDateString()]);
        $players = Player::factory()->forTeam($this->team)->count(3)->create();
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", [
            'team_score' => 2, 'opponent_score' => 1, 'participants' => $players->pluck('id')->all(),
        ])->assertOk()->assertJsonPath('data.status', 'Completed');

        $match->refresh();
        $this->assertSame(2, $match->team_score);
        $this->assertSame(1, $match->opponent_score);
        $this->assertSame($this->coach->id, $match->result_recorded_by);
        $this->assertSame(3, $match->participants()->count());
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'match', 'auditable_id' => $match->id, 'action' => 'result_recorded']);
    }

    public function test_result_on_match_day_is_allowed(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create(['match_date' => now()->toDateString()]);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", ['team_score' => 0, 'opponent_score' => 0, 'participants' => []])
            ->assertOk();
    }

    public function test_result_entry_is_blocked_for_future_match(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create(['match_date' => now()->addDay()->toDateString()]);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", ['team_score' => 1, 'opponent_score' => 0, 'participants' => []])
            ->assertStatus(422);
        $this->assertSame('Scheduled', $match->fresh()->status);
    }

    public function test_scores_must_be_non_negative_whole_numbers(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create();
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", ['team_score' => -1, 'opponent_score' => 2.5, 'participants' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['team_score', 'opponent_score']);
        $this->assertSame('Scheduled', $match->fresh()->status);
    }

    public function test_participants_must_be_registered_in_the_matchs_team(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create();
        $outsider = Player::factory()->forTeam($this->otherTeam)->create();
        $archived = Player::factory()->forTeam($this->team)->create(['is_archived' => true]);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", [
            'team_score' => 1, 'opponent_score' => 0, 'participants' => [$outsider->id, $archived->id],
        ])->assertStatus(422)->assertJsonValidationErrors(['participants']);

        $this->assertSame('Scheduled', $match->fresh()->status);
        $this->assertSame(0, $match->participants()->count());
    }

    public function test_unavailable_players_need_confirmation(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create();
        $injured = Player::factory()->forTeam($this->team)->create(['availability_status' => 'Injured']);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", [
            'team_score' => 1, 'opponent_score' => 0, 'participants' => [$injured->id],
        ])->assertStatus(422)->assertJsonPath('unavailable.0.id', $injured->id);

        $this->postJson("/api/matches/{$match->id}/result", [
            'team_score' => 1, 'opponent_score' => 0, 'participants' => [$injured->id], 'confirm_unavailable' => true,
        ])->assertOk();

        $this->assertTrue((bool) $match->participants()->first()->pivot->confirmed_unavailable);
    }

    public function test_completed_result_can_be_corrected(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create([
            'status' => 'Completed', 'team_score' => 1, 'opponent_score' => 1,
        ]);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", ['team_score' => 2, 'opponent_score' => 1, 'participants' => []])
            ->assertOk();
        $this->assertSame(2, $match->fresh()->team_score);
        $this->assertDatabaseHas('audit_logs', ['auditable_id' => $match->id, 'action' => 'result_updated']);
    }

    public function test_coach_of_another_team_cannot_record_result(): void
    {
        $match = GameMatch::factory()->forTeam($this->otherTeam)->create();
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", ['team_score' => 1, 'opponent_score' => 0, 'participants' => []])
            ->assertStatus(403);
    }

    public function test_open_match_details_can_be_edited_but_not_a_completed_match(): void
    {
        $coach = User::factory()->coach()->create();
        $team = Team::factory()->create();
        $coach->teams()->attach($team->id);
        $match = GameMatch::factory()->forTeam($team)->create(['match_date' => now()->addDays(3)->toDateString()]);
        Sanctum::actingAs($coach);

        $payload = [
            'opponent_name' => 'New Opponent', 'match_date' => now()->addDays(4)->toDateString(),
            'match_time' => '18:00', 'venue' => null, 'home_away' => 'away',
        ];
        $this->putJson("/api/matches/{$match->id}", $payload)->assertOk()->assertJsonPath('data.opponent_name', 'New Opponent');
        $this->putJson("/api/matches/{$match->id}", ['opponent_name' => ''] + $payload)
            ->assertStatus(422)->assertJsonValidationErrors(['opponent_name']);

        $match->forceFill(['status' => 'Completed', 'team_score' => 1, 'opponent_score' => 0])->save();
        $this->putJson("/api/matches/{$match->id}", $payload)->assertStatus(422);
    }

    public function test_completed_match_cannot_be_cancelled(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create(['status' => 'Completed', 'team_score' => 1, 'opponent_score' => 0]);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/cancel")->assertStatus(422);
        $this->assertSame('Completed', $match->fresh()->status);
    }

    public function test_postponing_requires_a_new_date(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create(['match_date' => now()->addDays(2)->toDateString()]);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/postpone", [])
            ->assertStatus(422)->assertJsonValidationErrors(['match_date']);

        $newDate = now()->addDays(9)->toDateString();
        $this->postJson("/api/matches/{$match->id}/postpone", ['match_date' => $newDate, 'match_time' => '19:00'])
            ->assertOk()->assertJsonPath('data.status', 'Postponed');
        $this->assertSame($newDate, $match->fresh()->match_date);
    }

    public function test_cancelled_match_cannot_get_a_result(): void
    {
        $match = GameMatch::factory()->forTeam($this->team)->create(['status' => 'Cancelled']);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$match->id}/result", ['team_score' => 1, 'opponent_score' => 0, 'participants' => []])
            ->assertStatus(422);
    }
}
