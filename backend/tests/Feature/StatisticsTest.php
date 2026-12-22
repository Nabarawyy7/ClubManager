<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\PlayerStatistic;
use App\Models\Sport;
use App\Models\SportIndicator;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** UC-05 Define Sport Indicators (FR-33) and UC-15 Record Player Statistics (FR-34 to FR-36, NFR-23). */
class StatisticsTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;
    private User $coach;
    private Player $p1;
    private Player $p2;
    private GameMatch $match;
    private SportIndicator $goals;
    private SportIndicator $assists;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = Team::factory()->create();
        $this->coach = User::factory()->coach()->create();
        $this->coach->teams()->attach($this->team->id);
        $this->p1 = Player::factory()->forTeam($this->team)->create(['full_name' => 'Ali Samir']);
        $this->p2 = Player::factory()->forTeam($this->team)->create(['full_name' => 'Hamza Adel']);
        $this->match = $this->completedMatch(now()->subDays(3)->toDateString(), [$this->p1->id, $this->p2->id]);
        $this->goals = SportIndicator::create(['sport_id' => $this->team->sport_id, 'name' => 'Goals', 'sort_order' => 1]);
        $this->assists = SportIndicator::create(['sport_id' => $this->team->sport_id, 'name' => 'Assists', 'sort_order' => 2]);
    }

    private function completedMatch(string $date, array $players): GameMatch
    {
        $m = GameMatch::factory()->forTeam($this->team)->create([
            'match_date' => $date, 'status' => 'Completed', 'team_score' => 2, 'opponent_score' => 1,
        ]);
        $m->participants()->sync($players);

        return $m;
    }

    private function save(GameMatch $match, array $entries)
    {
        return $this->putJson("/api/matches/{$match->id}/statistics", ['entries' => $entries]);
    }

    // ---- UC-05 / FR-33 ----

    public function test_admin_adds_an_indicator_and_names_are_unique_within_a_sport(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/indicators', ['sport_id' => $this->team->sport_id, 'name' => 'Shots'])
            ->assertCreated()->assertJsonPath('data.name', 'Shots')->assertJsonPath('data.is_active', true);

        $this->postJson('/api/indicators', ['sport_id' => $this->team->sport_id, 'name' => ' goals '])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);

        // The same name is fine in another sport.
        $other = Sport::factory()->create();
        $this->postJson('/api/indicators', ['sport_id' => $other->id, 'name' => 'Goals'])->assertCreated();
    }

    public function test_indicator_needs_a_name_and_an_active_sport(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->postJson('/api/indicators', ['sport_id' => $this->team->sport_id, 'name' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);

        $inactive = Sport::factory()->create(['is_active' => false]);
        $this->postJson('/api/indicators', ['sport_id' => $inactive->id, 'name' => 'Goals'])
            ->assertStatus(422)->assertJsonValidationErrors(['sport_id']);
    }

    public function test_empty_display_order_adds_the_indicator_at_the_end(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        // The form sends null when "Display order" is left empty.
        $this->postJson('/api/indicators', [
            'sport_id' => $this->team->sport_id, 'name' => 'Shots', 'description' => null, 'sort_order' => null,
        ])->assertCreated()->assertJsonPath('data.sort_order', 3);
    }

    public function test_only_admin_manages_indicators(): void
    {
        Sanctum::actingAs($this->coach);
        $this->postJson('/api/indicators', ['sport_id' => $this->team->sport_id, 'name' => 'Shots'])->assertStatus(403);
        $this->postJson("/api/indicators/{$this->goals->id}/deactivate")->assertStatus(403);
        $this->getJson('/api/indicators')->assertOk()->assertJsonPath('can_manage', false);
    }

    public function test_used_indicator_cannot_be_deleted_only_deactivated(): void
    {
        PlayerStatistic::create(['match_id' => $this->match->id, 'player_id' => $this->p1->id, 'sport_indicator_id' => $this->goals->id, 'value' => 1]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->deleteJson("/api/indicators/{$this->goals->id}")
            ->assertStatus(409)->assertJsonPath('dependencies.statistics', 1)->assertJsonPath('can_deactivate', true);

        $this->postJson("/api/indicators/{$this->goals->id}/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("/api/indicators/{$this->goals->id}/deactivate")->assertStatus(422);
        $this->assertDatabaseHas('player_statistics', ['sport_indicator_id' => $this->goals->id]);

        // An unused indicator can be deleted.
        $this->deleteJson("/api/indicators/{$this->assists->id}")->assertOk();
        $this->assertDatabaseMissing('sport_indicators', ['id' => $this->assists->id]);
    }

    // ---- UC-15 / FR-34, FR-35 ----

    public function test_coach_records_statistics_for_a_completed_match(): void
    {
        Sanctum::actingAs($this->coach);

        $this->getJson("/api/matches/{$this->match->id}/statistics")
            ->assertOk()->assertJsonPath('can_edit', true)->assertJsonCount(2, 'players')->assertJsonCount(2, 'indicators');

        $this->save($this->match, [
            ['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 2],
            ['player_id' => $this->p2->id, 'indicator_id' => $this->assists->id, 'value' => 1],
            ['player_id' => $this->p2->id, 'indicator_id' => $this->goals->id, 'value' => null],
        ])->assertOk()->assertJsonPath("values.{$this->p1->id}.{$this->goals->id}", 2);

        $this->assertDatabaseCount('player_statistics', 2);
        $this->assertDatabaseHas('player_statistics', ['player_id' => $this->p1->id, 'sport_indicator_id' => $this->goals->id, 'value' => 2, 'recorded_by' => $this->coach->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'statistics', 'auditable_type' => 'match', 'auditable_id' => $this->match->id]);
    }

    public function test_editing_and_clearing_values_updates_the_entries(): void
    {
        Sanctum::actingAs($this->coach);
        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 2]])->assertOk();

        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 3]])->assertOk();
        $this->assertDatabaseHas('player_statistics', ['player_id' => $this->p1->id, 'value' => 3, 'updated_by' => $this->coach->id]);

        $log = AuditLog::where('action', 'statistics')->latest('id')->first();
        $this->assertSame(['from' => 2, 'to' => 3], array_values($log->changes)[0]);

        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => null]])->assertOk();
        $this->assertDatabaseCount('player_statistics', 0);
    }

    public function test_invalid_values_are_rejected(): void
    {
        Sanctum::actingAs($this->coach);

        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => -1]])
            ->assertStatus(422)->assertJsonValidationErrors(['entries.0.value']);
        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 1.5]])
            ->assertStatus(422)->assertJsonValidationErrors(['entries.0.value']);

        $outsider = Player::factory()->forTeam($this->team)->create();
        $this->save($this->match, [['player_id' => $outsider->id, 'indicator_id' => $this->goals->id, 'value' => 1]])
            ->assertStatus(422)->assertJsonValidationErrors(['entries.0.player_id']);

        $this->assertDatabaseCount('player_statistics', 0);
    }

    public function test_indicator_from_another_sport_is_rejected(): void
    {
        $other = SportIndicator::create(['sport_id' => Sport::factory()->create()->id, 'name' => 'Rebounds']);
        Sanctum::actingAs($this->coach);

        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $other->id, 'value' => 4]])
            ->assertStatus(422)->assertJsonValidationErrors(['entries.0.indicator_id']);
    }

    public function test_deactivated_indicator_accepts_no_new_values_but_keeps_old_ones_editable(): void
    {
        PlayerStatistic::create(['match_id' => $this->match->id, 'player_id' => $this->p1->id, 'sport_indicator_id' => $this->goals->id, 'value' => 1]);
        $this->goals->update(['is_active' => false]);
        Sanctum::actingAs($this->coach);

        $this->save($this->match, [['player_id' => $this->p2->id, 'indicator_id' => $this->goals->id, 'value' => 1]])
            ->assertStatus(422)->assertJsonValidationErrors(['entries.0.indicator_id']);
        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 2]])->assertOk();

        // The deactivated indicator still shows on this match because it has a value.
        $this->getJson("/api/matches/{$this->match->id}/statistics")->assertJsonCount(2, 'indicators');
    }

    public function test_statistics_need_a_completed_match_and_permission(): void
    {
        $upcoming = GameMatch::factory()->forTeam($this->team)->create(['match_date' => now()->addDays(2)->toDateString()]);
        Sanctum::actingAs($this->coach);
        $this->save($upcoming, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 1]])->assertStatus(422);
        $this->getJson("/api/matches/{$upcoming->id}/statistics")->assertOk()->assertJsonPath('can_edit', false);

        Sanctum::actingAs(User::factory()->coach()->create());
        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 1]])->assertStatus(403);
        $this->getJson("/api/matches/{$this->match->id}/statistics")->assertStatus(403);

        // Admin views but does not record (same rule as match results).
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson("/api/matches/{$this->match->id}/statistics")->assertOk()->assertJsonPath('can_edit', false);
        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 1]])->assertStatus(403);

        Sanctum::actingAs(User::factory()->staff(['matches'])->create());
        $this->save($this->match, [['player_id' => $this->p1->id, 'indicator_id' => $this->goals->id, 'value' => 1]])->assertOk();
    }

    // ---- FR-36 / NFR-23 ----

    public function test_season_totals_equal_the_sum_of_match_entries(): void
    {
        $year = (int) now()->year;
        $second = $this->completedMatch(now()->subDays(1)->toDateString(), [$this->p1->id]);
        $lastSeason = $this->completedMatch(($year - 1).'-06-01', [$this->p1->id]);
        foreach ([[$this->match, 2], [$second, 1], [$lastSeason, 5]] as [$m, $v]) {
            PlayerStatistic::create(['match_id' => $m->id, 'player_id' => $this->p1->id, 'sport_indicator_id' => $this->goals->id, 'value' => $v]);
        }
        PlayerStatistic::create(['match_id' => $this->match->id, 'player_id' => $this->p2->id, 'sport_indicator_id' => $this->goals->id, 'value' => 1]);

        Sanctum::actingAs($this->coach);
        $player = $this->getJson("/api/players/{$this->p1->id}/statistics?season={$year}")->assertOk();
        $player->assertJsonPath('season', $year)->assertJsonPath('appearances', 2)
            ->assertJsonPath('totals.0.name', 'Goals')->assertJsonPath('totals.0.total', 3);
        $this->assertEquals([$year, $year - 1], $player->json('seasons'));

        $this->getJson("/api/players/{$this->p1->id}/statistics?season=".($year - 1))->assertJsonPath('totals.0.total', 5);

        $team = $this->getJson("/api/teams/{$this->team->id}/statistics?season={$year}")->assertOk();
        $team->assertJsonPath("team_totals.{$this->goals->id}", 4)->assertJsonCount(2, 'players')->assertJsonPath('matches_with_statistics', 2);
    }

    public function test_correcting_a_result_removes_statistics_of_players_taken_out(): void
    {
        PlayerStatistic::create(['match_id' => $this->match->id, 'player_id' => $this->p2->id, 'sport_indicator_id' => $this->goals->id, 'value' => 1]);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/matches/{$this->match->id}/result", [
            'team_score' => 2, 'opponent_score' => 1, 'participants' => [$this->p1->id],
        ])->assertOk()->assertJsonPath('next.record_statistics_available', true);

        $this->assertDatabaseMissing('player_statistics', ['player_id' => $this->p2->id]);
    }

    public function test_match_detail_offers_statistics(): void
    {
        Sanctum::actingAs($this->coach);
        $this->getJson("/api/matches/{$this->match->id}")
            ->assertOk()->assertJsonPath('permissions.can_record_statistics', true)->assertJsonPath('statistics_count', 0);
    }
}
