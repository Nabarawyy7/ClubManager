<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Club;
use App\Models\GameMatch;
use App\Models\Player;
use App\Models\Sport;
use App\Models\Team;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the first-implementation demonstration.
 * All demo accounts use the password: Password123
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Safe to run again: existing demo data is never added twice.
        if (User::where('email', 'admin@club.test')->exists()) {
            $this->command?->info('Demo data already present: nothing added.');

            return;
        }

        // All or nothing, so a run that stops halfway leaves no partial data behind.
        DB::transaction(fn () => $this->seedDemoData());
    }

    private function seedDemoData(): void
    {
        $admin = User::create([
            'name' => 'Mona Admin', 'email' => 'admin@club.test', 'password' => 'Password123',
            'role' => 'admin', 'is_active' => true,
        ]);
        $coach = User::create([
            'name' => 'Karim Coach', 'email' => 'coach@club.test', 'password' => 'Password123',
            'role' => 'coach', 'is_active' => true,
        ]);
        $coach2 = User::create([
            'name' => 'Yara Coach', 'email' => 'coach2@club.test', 'password' => 'Password123',
            'role' => 'coach', 'is_active' => true,
        ]);
        User::create([
            'name' => 'Omar Staff', 'email' => 'staff@club.test', 'password' => 'Password123',
            'role' => 'staff', 'modules' => ['players', 'teams', 'matches', 'training'], 'is_active' => true,
        ]);
        User::create([
            'name' => 'Laila Reception', 'email' => 'reception@club.test', 'password' => 'Password123',
            'role' => 'staff', 'modules' => [], 'is_active' => true,
        ]);
        User::create([
            'name' => 'Old Account', 'email' => 'inactive@club.test', 'password' => 'Password123',
            'role' => 'coach', 'is_active' => false,
        ]);

        $sports = [];
        foreach (['Football', 'Basketball', 'Volleyball', 'Handball'] as $name) {
            $sports[$name] = Sport::create(['name' => $name, 'is_active' => true]);
        }

        $fbU17 = Team::create(['sport_id' => $sports['Football']->id, 'name' => 'Football U17', 'category' => 'Boys U17']);
        $fbSenior = Team::create(['sport_id' => $sports['Football']->id, 'name' => 'Football First Team', 'category' => 'Men Senior']);
        $bbU19 = Team::create(['sport_id' => $sports['Basketball']->id, 'name' => 'Basketball U19', 'category' => 'Girls U19']);
        $vbSenior = Team::create(['sport_id' => $sports['Volleyball']->id, 'name' => 'Volleyball Senior', 'category' => 'Women Senior']);

        $fbU17->coaches()->attach($coach->id);
        $fbSenior->coaches()->attach($coach->id);
        $bbU19->coaches()->attach($coach2->id);
        $vbSenior->coaches()->attach($coach2->id);

        // FR-07: the club's general information.
        Club::create([
            'name' => 'EUI Sports Club', 'address' => 'Knowledge City, New Administrative Capital, Cairo',
            'phone' => '+20 2 1234 5678', 'email' => 'info@club.test', 'website' => 'https://club.test',
            'founded_year' => 2019, 'updated_by' => $admin->id,
        ]);

        $roster = [
            [$fbU17, 'FB-001', 'Youssef Hassan', '2009-03-14', 'Goalkeeper', 'Available'],
            [$fbU17, 'FB-002', 'Ahmed Mostafa', '2009-07-02', 'Defender', 'Available'],
            [$fbU17, 'FB-003', 'Omar Khaled', '2009-11-21', 'Defender', 'Available'],
            [$fbU17, 'FB-004', 'Mohamed Tarek', '2010-01-09', 'Midfielder', 'Injured'],
            [$fbU17, 'FB-005', 'Ali Samir', '2009-05-30', 'Midfielder', 'Available'],
            [$fbU17, 'FB-006', 'Hamza Adel', '2009-09-17', 'Forward', 'Available'],
            [$fbU17, 'FB-007', 'Seif Ibrahim', '2010-02-25', 'Forward', 'Suspended'],
            [$fbSenior, 'FB-101', 'Mahmoud Fathy', '1998-04-11', 'Goalkeeper', 'Available'],
            [$fbSenior, 'FB-102', 'Karim Nabil', '1999-08-19', 'Defender', 'Available'],
            [$fbSenior, 'FB-103', 'Hassan Eid', '2001-12-03', 'Midfielder', 'Available'],
            [$fbSenior, 'FB-104', 'Mostafa Gamal', '2000-06-27', 'Forward', 'Available'],
            [$bbU19, 'BB-001', 'Salma Ashraf', '2007-03-08', 'Point Guard', 'Available'],
            [$bbU19, 'BB-002', 'Nour Hany', '2007-10-15', 'Shooting Guard', 'Available'],
            [$bbU19, 'BB-003', 'Farida Sherif', '2008-01-22', 'Center', 'Unavailable'],
            [$bbU19, 'BB-004', 'Malak Wael', '2007-06-05', 'Forward', 'Available'],
            [$vbSenior, 'VB-001', 'Habiba Magdy', '2000-02-14', 'Setter', 'Available'],
            [$vbSenior, 'VB-002', 'Jana Emad', '2001-09-30', 'Libero', 'Available'],
            [$vbSenior, 'VB-003', 'Mariam Fouad', '1999-11-11', 'Outside Hitter', 'Available'],
        ];

        $day = fn (int $offset) => now()->addDays($offset)->toDateString();

        // UC-12: administrative notes and expected return dates for the players who are not Available.
        $availability = [
            'FB-004' => ['Hamstring injury reported after training.', $day(10)],
            'FB-007' => ['Suspended for two matches after a red card.', $day(6)],
            'BB-003' => ['Away for school exams.', $day(-1)], // return date passed: shows as overdue
        ];

        foreach ($roster as [$team, $code, $name, $dob, $position, $status]) {
            Player::create([
                'player_code' => $code, 'full_name' => $name, 'date_of_birth' => $dob,
                'sport_id' => $team->sport_id, 'team_id' => $team->id, 'position' => $position,
                'availability_status' => $status,
                'availability_note' => $availability[$code][0] ?? null,
                'expected_return_date' => $availability[$code][1] ?? null,
                'availability_updated_at' => now(),
                'created_by' => $admin->id, 'updated_by' => $admin->id,
            ]);
        }

        // Played but no result yet: ready for the UC-11 demo.
        GameMatch::create([
            'sport_id' => $fbU17->sport_id, 'team_id' => $fbU17->id, 'opponent_name' => 'Al Ahly U17',
            'match_date' => $day(-2), 'match_time' => '17:00:00', 'venue' => 'Club Main Pitch',
            'home_away' => 'home', 'status' => 'Scheduled', 'created_by' => $admin->id,
        ]);
        // Already completed, with a result.
        $done = GameMatch::create([
            'sport_id' => $fbU17->sport_id, 'team_id' => $fbU17->id, 'opponent_name' => 'Zamalek U17',
            'match_date' => $day(-9), 'match_time' => '16:00:00', 'venue' => 'Zamalek Stadium',
            'home_away' => 'away', 'status' => 'Completed', 'team_score' => 2, 'opponent_score' => 1,
            'result_recorded_by' => $coach->id, 'result_recorded_at' => now()->subDays(9), 'created_by' => $admin->id,
        ]);
        $done->participants()->sync(Player::where('team_id', $fbU17->id)->where('availability_status', 'Available')->pluck('id'));
        // Upcoming (result entry is blocked: UC-11 E1).
        GameMatch::create([
            'sport_id' => $fbU17->sport_id, 'team_id' => $fbU17->id, 'opponent_name' => 'Pyramids U17',
            'match_date' => $day(5), 'match_time' => '18:30:00', 'venue' => 'Club Main Pitch',
            'home_away' => 'home', 'status' => 'Scheduled', 'created_by' => $admin->id,
        ]);
        GameMatch::create([
            'sport_id' => $fbSenior->sport_id, 'team_id' => $fbSenior->id, 'opponent_name' => 'ENPPI',
            'match_date' => $day(3), 'match_time' => '20:00:00', 'venue' => null,
            'home_away' => 'away', 'status' => 'Scheduled', 'created_by' => $admin->id,
        ]);
        GameMatch::create([
            'sport_id' => $bbU19->sport_id, 'team_id' => $bbU19->id, 'opponent_name' => 'Heliopolis U19',
            'match_date' => $day(-1), 'match_time' => '19:00:00', 'venue' => 'Indoor Hall',
            'home_away' => 'home', 'status' => 'Scheduled', 'created_by' => $admin->id,
        ]);
        GameMatch::create([
            'sport_id' => $vbSenior->sport_id, 'team_id' => $vbSenior->id, 'opponent_name' => 'Sporting Club',
            'match_date' => $day(7), 'match_time' => '17:30:00', 'venue' => 'Indoor Hall',
            'home_away' => 'home', 'status' => 'Scheduled', 'created_by' => $admin->id,
        ]);

        // Training sessions (UC-08) with attendance (UC-09).
        $session = fn (Team $team, int $offset, string $start, string $end, ?string $location) => TrainingSession::create([
            'team_id' => $team->id, 'session_date' => $day($offset), 'start_time' => $start, 'end_time' => $end,
            'location' => $location, 'status' => 'Scheduled', 'created_by' => $coach->id,
        ]);

        // Two past Football U17 sessions with attendance, one past without (ready for the demo).
        $statuses = [
            -7 => ['FB-001' => 'Present', 'FB-002' => 'Present', 'FB-003' => 'Late', 'FB-004' => 'Excused',
                'FB-005' => 'Present', 'FB-006' => 'Absent', 'FB-007' => 'Present'],
            -4 => ['FB-001' => 'Present', 'FB-002' => 'Absent', 'FB-003' => 'Present', 'FB-004' => 'Excused',
                'FB-005' => 'Present', 'FB-006' => 'Present', 'FB-007' => 'Late'],
        ];
        foreach ($statuses as $offset => $marks) {
            $s = $session($fbU17, $offset, '16:00:00', '17:30:00', 'Club Main Pitch');
            foreach ($marks as $code => $status) {
                Attendance::create([
                    'training_session_id' => $s->id,
                    'player_id' => Player::where('player_code', $code)->value('id'),
                    'status' => $status,
                    'recorded_by' => $coach->id,
                ]);
            }
        }
        $session($fbU17, -1, '16:00:00', '17:30:00', 'Club Main Pitch');
        $session($fbU17, 2, '16:00:00', '17:30:00', 'Club Main Pitch');
        $session($fbSenior, 1, '19:00:00', '20:30:00', 'Club Main Pitch');
        $session($bbU19, 0, '17:00:00', '18:30:00', 'Indoor Hall');
        $session($vbSenior, 4, '18:00:00', '19:30:00', 'Indoor Hall');

        // Deliverable 05 demo data: indicators, statistics and staff records.
        $this->call(Deliverable05Seeder::class);
    }
}
