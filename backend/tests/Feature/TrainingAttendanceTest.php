<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Player;
use App\Models\Team;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** UC-08 Schedule Training Session (FR-23, FR-24) and UC-09 Record Attendance (FR-25 to FR-27). */
class TrainingAttendanceTest extends TestCase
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'team_id' => $this->team->id,
            'session_date' => now()->addDays(2)->toDateString(),
            'start_time' => '16:00',
            'end_time' => '17:30',
            'location' => 'Main Pitch',
        ], $overrides);
    }

    public function test_coach_schedules_training_for_own_team(): void
    {
        Sanctum::actingAs($this->coach);

        $this->postJson('/api/training-sessions', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'Scheduled');
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'training', 'action' => 'created']);
    }

    public function test_team_date_and_times_are_required(): void
    {
        Sanctum::actingAs($this->coach);

        $this->postJson('/api/training-sessions', ['location' => 'Pitch'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['team_id', 'session_date', 'start_time', 'end_time'])
            ->assertJsonMissingValidationErrors(['location']);
    }

    public function test_end_time_must_be_after_start_time(): void
    {
        Sanctum::actingAs($this->coach);

        $this->postJson('/api/training-sessions', $this->payload(['start_time' => '17:00', 'end_time' => '16:00']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_time']);
    }

    public function test_overlapping_sessions_of_same_team_are_rejected_with_the_conflict_shown(): void
    {
        Sanctum::actingAs($this->coach);
        $this->postJson('/api/training-sessions', $this->payload())->assertCreated();

        $response = $this->postJson('/api/training-sessions', $this->payload(['start_time' => '17:00', 'end_time' => '18:00']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_time']);
        $this->assertStringContainsString('16:00 to 17:30', $response->json('errors.start_time.0'));

        // Back-to-back is not an overlap.
        $this->postJson('/api/training-sessions', $this->payload(['start_time' => '17:30', 'end_time' => '18:30']))
            ->assertCreated();
    }

    public function test_coach_cannot_schedule_for_another_team(): void
    {
        Sanctum::actingAs($this->coach);

        $this->postJson('/api/training-sessions', $this->payload(['team_id' => $this->otherTeam->id]))
            ->assertStatus(403);
    }

    public function test_staff_needs_the_training_module(): void
    {
        Sanctum::actingAs(User::factory()->staff(['players'])->create());
        $this->getJson('/api/training-sessions')->assertStatus(403);
        $this->postJson('/api/training-sessions', $this->payload())->assertStatus(403);

        Sanctum::actingAs(User::factory()->staff(['training'])->create());
        $this->postJson('/api/training-sessions', $this->payload())->assertCreated();
    }

    public function test_coach_lists_only_own_teams_sessions(): void
    {
        TrainingSession::factory()->forTeam($this->team)->create();
        TrainingSession::factory()->forTeam($this->otherTeam)->create();
        Sanctum::actingAs($this->coach);

        $this->getJson('/api/training-sessions')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_cancelling_a_session_with_attendance_needs_confirmation_and_keeps_it(): void
    {
        $session = TrainingSession::factory()->forTeam($this->team)->create();
        $player = Player::factory()->forTeam($this->team)->create();
        Attendance::create(['training_session_id' => $session->id, 'player_id' => $player->id, 'status' => 'Present']);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/training-sessions/{$session->id}/cancel")
            ->assertStatus(409)->assertJsonPath('needs_confirmation', true);
        $this->assertSame('Scheduled', $session->fresh()->status);

        $this->postJson("/api/training-sessions/{$session->id}/cancel", ['confirm' => true])->assertOk();
        $this->assertSame('Cancelled', $session->fresh()->status);
        $this->assertSame(1, $session->attendances()->count());
    }

    public function test_session_with_attendance_cannot_be_moved(): void
    {
        $session = TrainingSession::factory()->forTeam($this->team)->create();
        $player = Player::factory()->forTeam($this->team)->create();
        Attendance::create(['training_session_id' => $session->id, 'player_id' => $player->id, 'status' => 'Present']);
        Sanctum::actingAs($this->coach);

        $this->putJson("/api/training-sessions/{$session->id}", [
            'session_date' => $session->session_date, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'Hall',
        ])->assertStatus(422)->assertJsonValidationErrors(['session_date']);

        // Changing only the location is fine.
        $this->putJson("/api/training-sessions/{$session->id}", [
            'session_date' => $session->session_date, 'start_time' => '16:00', 'end_time' => '17:30', 'location' => 'Hall',
        ])->assertOk();
        $this->assertSame('Hall', $session->fresh()->location);
    }

    public function test_coach_records_attendance_for_team_players(): void
    {
        $session = TrainingSession::factory()->forTeam($this->team)->create();
        [$a, $b] = Player::factory()->forTeam($this->team)->count(2)->create()->all();
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/training-sessions/{$session->id}/attendance", ['records' => [
            ['player_id' => $a->id, 'status' => 'Present'],
            ['player_id' => $b->id, 'status' => 'Late'],
        ]])->assertOk()->assertJsonPath('changed', 2);

        $this->assertDatabaseHas('attendances', ['player_id' => $b->id, 'status' => 'Late', 'recorded_by' => $this->coach->id]);
        $this->assertDatabaseHas('audit_logs', ['auditable_id' => $session->id, 'action' => 'attendance_recorded']);
    }

    public function test_attendance_cannot_be_recorded_for_a_future_or_cancelled_session(): void
    {
        $future = TrainingSession::factory()->forTeam($this->team)->create(['session_date' => now()->addDay()->toDateString()]);
        $cancelled = TrainingSession::factory()->forTeam($this->team)->create(['status' => 'Cancelled']);
        $player = Player::factory()->forTeam($this->team)->create();
        Sanctum::actingAs($this->coach);

        $records = ['records' => [['player_id' => $player->id, 'status' => 'Present']]];
        $this->postJson("/api/training-sessions/{$future->id}/attendance", $records)->assertStatus(422);
        $this->postJson("/api/training-sessions/{$cancelled->id}/attendance", $records)->assertStatus(422);
        $this->assertSame(0, Attendance::count());
    }

    public function test_only_current_team_players_can_be_marked(): void
    {
        $session = TrainingSession::factory()->forTeam($this->team)->create();
        $outsider = Player::factory()->forTeam($this->otherTeam)->create();
        $archived = Player::factory()->forTeam($this->team)->create(['is_archived' => true]);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/training-sessions/{$session->id}/attendance", ['records' => [
            ['player_id' => $outsider->id, 'status' => 'Present'],
            ['player_id' => $archived->id, 'status' => 'Present'],
        ]])->assertStatus(422)->assertJsonValidationErrors(['records']);
        $this->assertSame(0, Attendance::count());
    }

    public function test_invalid_status_is_rejected(): void
    {
        $session = TrainingSession::factory()->forTeam($this->team)->create();
        $player = Player::factory()->forTeam($this->team)->create();
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/training-sessions/{$session->id}/attendance", ['records' => [
            ['player_id' => $player->id, 'status' => 'Sick'],
        ]])->assertStatus(422)->assertJsonValidationErrors(['records.0.status']);
    }

    public function test_injured_player_can_still_be_marked(): void
    {
        $session = TrainingSession::factory()->forTeam($this->team)->create();
        $injured = Player::factory()->forTeam($this->team)->create(['availability_status' => 'Injured']);
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/training-sessions/{$session->id}/attendance", ['records' => [
            ['player_id' => $injured->id, 'status' => 'Excused'],
        ]])->assertOk();
    }

    public function test_correction_is_logged_with_user_and_old_value(): void
    {
        $session = TrainingSession::factory()->forTeam($this->team)->create();
        $player = Player::factory()->forTeam($this->team)->create();
        Attendance::create(['training_session_id' => $session->id, 'player_id' => $player->id, 'status' => 'Absent']);
        $staff = User::factory()->staff(['training'])->create();
        Sanctum::actingAs($staff);

        $this->postJson("/api/training-sessions/{$session->id}/attendance", ['records' => [
            ['player_id' => $player->id, 'status' => 'Late'],
        ]])->assertOk();

        $log = \App\Models\AuditLog::where('action', 'attendance_corrected')->firstOrFail();
        $this->assertSame($staff->id, $log->user_id);
        $this->assertSame('Absent', $log->changes[$player->full_name]['from']);
        $this->assertSame('Late', $log->changes[$player->full_name]['to']);
    }

    public function test_coach_of_another_team_cannot_record_attendance(): void
    {
        $session = TrainingSession::factory()->forTeam($this->otherTeam)->create();
        $player = Player::factory()->forTeam($this->otherTeam)->create();
        Sanctum::actingAs($this->coach);

        $this->postJson("/api/training-sessions/{$session->id}/attendance", ['records' => [
            ['player_id' => $player->id, 'status' => 'Present'],
        ]])->assertStatus(403);
    }

    public function test_attendance_percentage_counts_present_and_late_and_skips_cancelled_sessions(): void
    {
        $player = Player::factory()->forTeam($this->team)->create();
        $marks = ['Present', 'Late', 'Absent', 'Excused'];
        foreach ($marks as $status) {
            $s = TrainingSession::factory()->forTeam($this->team)->create();
            Attendance::create(['training_session_id' => $s->id, 'player_id' => $player->id, 'status' => $status]);
        }
        $cancelled = TrainingSession::factory()->forTeam($this->team)->create(['status' => 'Cancelled']);
        Attendance::create(['training_session_id' => $cancelled->id, 'player_id' => $player->id, 'status' => 'Absent']);
        Sanctum::actingAs($this->coach);

        // 2 of 4 held sessions (the cancelled one does not count) = 50%.
        // JSON sends 50.0 as 50, so compare the value, not the int/float type.
        $profile = $this->getJson("/api/players/{$player->id}")->assertOk()
            ->assertJsonPath('summary.sessions_held', 4);
        $this->assertEquals(50, $profile->json('summary.attendance_percentage'));

        $team = $this->getJson("/api/teams/{$this->team->id}/attendance")->assertOk()
            ->assertJsonPath('data.0.attended', 2);
        $this->assertEquals(50, $team->json('data.0.percentage'));
    }

    public function test_dashboard_shows_upcoming_training(): void
    {
        TrainingSession::factory()->forTeam($this->team)->create(['session_date' => now()->addDay()->toDateString()]);
        Sanctum::actingAs($this->coach);

        $this->getJson('/api/dashboard')->assertOk()->assertJsonCount(1, 'upcoming_training');
    }
}
