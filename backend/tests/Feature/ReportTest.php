<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\PlayerStatistic;
use App\Models\SportIndicator;
use App\Models\Team;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** UC-13 Generate Performance Report (FR-41, FR-42). */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;
    private Team $otherTeam;
    private User $coach;
    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = Team::factory()->create();
        $this->otherTeam = Team::factory()->create();
        $this->coach = User::factory()->coach()->create();
        $this->coach->teams()->attach($this->team->id);
        $this->player = Player::factory()->forTeam($this->team)->create(['full_name' => 'Ali Samir']);
        Player::factory()->forTeam($this->otherTeam)->create(['full_name' => 'Other Player']);

        $won = GameMatch::factory()->forTeam($this->team)->create([
            'match_date' => '2026-03-10', 'status' => 'Completed', 'team_score' => 3, 'opponent_score' => 1,
        ]);
        $won->participants()->sync([$this->player->id]);
        GameMatch::factory()->forTeam($this->team)->create([
            'match_date' => '2026-05-10', 'status' => 'Completed', 'team_score' => 0, 'opponent_score' => 2,
        ]);
        $goals = SportIndicator::create(['sport_id' => $this->team->sport_id, 'name' => 'Goals']);
        PlayerStatistic::create(['match_id' => $won->id, 'player_id' => $this->player->id, 'sport_indicator_id' => $goals->id, 'value' => 2]);

        $session = TrainingSession::factory()->create(['team_id' => $this->team->id, 'session_date' => '2026-03-01']);
        Attendance::create(['training_session_id' => $session->id, 'player_id' => $this->player->id, 'status' => 'Present']);
        $session2 = TrainingSession::factory()->create(['team_id' => $this->team->id, 'session_date' => '2026-03-03']);
        Attendance::create(['training_session_id' => $session2->id, 'player_id' => $this->player->id, 'status' => 'Absent']);
    }

    public function test_admin_generates_each_report_type(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        foreach (['players', 'teams', 'attendance', 'matches'] as $type) {
            $this->getJson("/api/reports?type={$type}")
                ->assertOk()->assertJsonStructure(['title', 'columns', 'rows', 'chart', 'summary', 'record_count']);
        }
        $this->getJson("/api/reports?type=performance&team_id={$this->team->id}")
            ->assertOk()->assertJsonPath('rows.0.player', 'Ali Samir')->assertJsonPath('rows.0.appearances', 1);
    }

    public function test_team_report_figures_match_the_data(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $row = collect($this->getJson("/api/reports?type=teams&team_id={$this->team->id}")->assertOk()->json('rows'))->first();
        $this->assertSame(2, $row['played']);
        $this->assertSame(1, $row['won']);
        $this->assertSame(1, $row['lost']);
        $this->assertSame(3, $row['scored']);
        $this->assertEquals(50, $row['attendance_pct']);
    }

    public function test_date_range_filters_the_report(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/reports?type=matches&team_id={$this->team->id}&from=2026-04-01&to=2026-06-30")
            ->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.result', 'Lost');
    }

    public function test_invalid_filter_combinations_are_rejected(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/reports?type=players&team_id={$this->otherTeam->id}&player_id={$this->player->id}")
            ->assertStatus(422)->assertJsonValidationErrors(['player_id']);
        $this->getJson("/api/reports?type=teams&sport_id={$this->otherTeam->sport_id}&team_id={$this->team->id}")
            ->assertStatus(422)->assertJsonValidationErrors(['team_id']);
        $this->getJson('/api/reports?type=matches&from=2026-05-01&to=2026-04-01')
            ->assertStatus(422)->assertJsonValidationErrors(['to']);
        $this->getJson('/api/reports?type=performance')
            ->assertStatus(422)->assertJsonValidationErrors(['sport_id']);
        $this->getJson('/api/reports?type=unknown')
            ->assertStatus(422)->assertJsonValidationErrors(['type']);
    }

    public function test_no_data_returns_an_empty_report(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/reports?type=matches&from=2020-01-01&to=2020-12-31')
            ->assertOk()->assertJsonCount(0, 'rows')->assertJsonPath('record_count', 0);
    }

    public function test_coach_only_reports_on_own_teams_and_staff_cannot_report(): void
    {
        Sanctum::actingAs($this->coach);
        $rows = $this->getJson('/api/reports?type=players')->assertOk()->json('rows');
        $this->assertSame(['Ali Samir'], array_column($rows, 'player'));
        $this->getJson("/api/reports?type=teams&team_id={$this->otherTeam->id}")->assertStatus(403);

        Sanctum::actingAs(User::factory()->staff(['players', 'teams', 'matches', 'training'])->create());
        $this->getJson('/api/reports?type=players')->assertStatus(403);
    }
}
