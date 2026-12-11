<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\TrainingSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrainingSession> */
class TrainingSessionFactory extends Factory
{
    protected $model = TrainingSession::class;

    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'session_date' => now()->subDay()->toDateString(),
            'start_time' => '16:00:00',
            'end_time' => '17:30:00',
            'location' => 'Main Pitch',
            'status' => 'Scheduled',
        ];
    }

    public function forTeam(Team $team): static
    {
        return $this->state(['team_id' => $team->id]);
    }
}
