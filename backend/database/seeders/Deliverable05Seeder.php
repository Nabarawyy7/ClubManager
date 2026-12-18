<?php

namespace Database\Seeders;

use App\Models\GameMatch;
use App\Models\Player;
use App\Models\PlayerStatistic;
use App\Models\Sport;
use App\Models\SportIndicator;
use App\Models\StaffMember;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Deliverable 05 demo data: performance indicators (UC-05), completed matches with
 * player statistics (UC-15) and coach/staff records (UC-06).
 *
 * Runs as part of DatabaseSeeder, and can also be run on its own on a database that was
 * seeded before Deliverable 05 (php artisan db:seed --class=Deliverable05Seeder).
 * It adds nothing if indicators already exist, so running it twice is safe.
 */
class Deliverable05Seeder extends Seeder
{
    public function run(): void
    {
        if (SportIndicator::exists()) {
            $this->command?->info('Deliverable 05 demo data already present: nothing added.');

            return;
        }

        DB::transaction(function () {
            $this->indicators();
            $this->statistics();
            $this->staffRecords();
        });
    }

    /** @var array<string, array<string, int>> sport name => indicator name => id */
    private array $ind = [];

    private function indicators(): void
    {
        $catalogue = [
            'Football' => ['Goals' => 'Goals scored', 'Assists' => 'Final pass before a goal', 'Shots on target' => null, 'Yellow cards' => null, 'Red cards' => null],
            'Basketball' => ['Points' => 'Points scored', 'Rebounds' => null, 'Assists' => null, 'Steals' => null],
            'Volleyball' => ['Points' => 'Attack points', 'Blocks' => null, 'Aces' => 'Serves won directly'],
            'Handball' => ['Goals' => null, 'Assists' => null, 'Saves' => 'Goalkeeper saves'],
        ];
        foreach ($catalogue as $sportName => $list) {
            $sport = Sport::where('name', $sportName)->first();
            if (! $sport) {
                continue;
            }
            $order = 0;
            foreach ($list as $name => $description) {
                $this->ind[$sportName][$name] = SportIndicator::create([
                    'sport_id' => $sport->id, 'name' => $name, 'description' => $description,
                    'is_active' => true, 'sort_order' => ++$order,
                ])->id;
            }
        }
    }

    private function statistics(): void
    {
        $admin = User::where('email', 'admin@club.test')->first();
        $coach = User::where('email', 'coach@club.test')->first();
        $coach2 = User::where('email', 'coach2@club.test')->first();
        $team = fn (string $name) => Team::where('name', $name)->first();
        $fbU17 = $team('Football U17');
        $fbSenior = $team('Football First Team');
        $bbU19 = $team('Basketball U19');
        $vbSenior = $team('Volleyball Senior');
        if (! $admin || ! $coach || ! $coach2 || ! $fbU17 || ! $fbSenior || ! $bbU19 || ! $vbSenior || ! isset($this->ind['Football'])) {
            $this->command?->warn('The base demo data is missing, so no demo statistics were added.');

            return;
        }

        $id = fn (string $code) => Player::where('player_code', $code)->value('id');
        $day = fn (int $offset) => now()->addDays($offset)->toDateString();

        $complete = function (Team $team, string $opponent, int $offset, string $homeAway, int $us, int $them, array $codes, User $by) use ($day, $admin, $id) {
            $m = GameMatch::create([
                'sport_id' => $team->sport_id, 'team_id' => $team->id, 'opponent_name' => $opponent,
                'match_date' => $day($offset), 'match_time' => '17:00:00',
                'venue' => $homeAway === 'home' ? 'Club Main Pitch' : null,
                'home_away' => $homeAway, 'status' => 'Completed', 'team_score' => $us, 'opponent_score' => $them,
                'result_recorded_by' => $by->id, 'result_recorded_at' => now()->addDays($offset), 'created_by' => $admin->id,
            ]);
            $m->participants()->sync(array_values(array_filter(array_map($id, $codes))));

            return $m;
        };
        $record = function (GameMatch $m, string $sport, array $values, User $by) use ($id) {
            $taking = $m->participants()->pluck('players.id')->all();
            foreach ($values as $code => $row) {
                $playerId = $id($code);
                if (! $playerId || ! in_array($playerId, $taking)) {
                    continue;
                }
                foreach ($row as $name => $value) {
                    PlayerStatistic::create([
                        'match_id' => $m->id, 'player_id' => $playerId, 'sport_indicator_id' => $this->ind[$sport][$name],
                        'value' => $value, 'recorded_by' => $by->id, 'updated_by' => $by->id,
                    ]);
                }
            }
        };

        // The match completed by DatabaseSeeder (Zamalek U17, 2-1), if it is there.
        $done = GameMatch::where('team_id', $fbU17->id)->where('opponent_name', 'Zamalek U17')->where('status', 'Completed')->first();
        if ($done) {
            $record($done, 'Football', [
                'FB-006' => ['Goals' => 1, 'Shots on target' => 3],
                'FB-005' => ['Goals' => 1, 'Assists' => 1, 'Shots on target' => 2],
                'FB-003' => ['Assists' => 1, 'Yellow cards' => 1],
                'FB-002' => ['Yellow cards' => 1],
            ], $coach);

            // FR-33: a used indicator that was later retired stays in the history.
            $fouls = SportIndicator::create(['sport_id' => $fbU17->sport_id, 'name' => 'Fouls', 'is_active' => true, 'sort_order' => 9]);
            if ($player = $id('FB-002')) {
                PlayerStatistic::create(['match_id' => $done->id, 'player_id' => $player, 'sport_indicator_id' => $fouls->id, 'value' => 2, 'recorded_by' => $coach->id]);
            }
            $fouls->update(['is_active' => false]);
        }

        $degla = $complete($fbU17, 'Wadi Degla U17', -16, 'home', 3, 3, ['FB-001', 'FB-002', 'FB-003', 'FB-004', 'FB-005', 'FB-006', 'FB-007'], $coach);
        $record($degla, 'Football', [
            'FB-006' => ['Goals' => 2, 'Shots on target' => 4],
            'FB-007' => ['Goals' => 1, 'Assists' => 1, 'Red cards' => 1],
            'FB-004' => ['Assists' => 2],
            'FB-005' => ['Shots on target' => 1, 'Yellow cards' => 1],
        ], $coach);

        $ismaily = $complete($fbSenior, 'Ismaily', -12, 'home', 1, 0, ['FB-101', 'FB-102', 'FB-103', 'FB-104'], $coach);
        $record($ismaily, 'Football', ['FB-104' => ['Goals' => 1, 'Shots on target' => 2], 'FB-103' => ['Assists' => 1]], $coach);
        $masry = $complete($fbSenior, 'Al Masry', -19, 'away', 0, 2, ['FB-101', 'FB-102', 'FB-103', 'FB-104'], $coach);
        $record($masry, 'Football', ['FB-104' => ['Shots on target' => 1], 'FB-102' => ['Yellow cards' => 1]], $coach);

        $gezira = $complete($bbU19, 'Gezira U19', -6, 'away', 64, 58, ['BB-001', 'BB-002', 'BB-004'], $coach2);
        $record($gezira, 'Basketball', [
            'BB-001' => ['Points' => 18, 'Rebounds' => 4, 'Assists' => 9, 'Steals' => 3],
            'BB-002' => ['Points' => 27, 'Rebounds' => 5, 'Assists' => 2, 'Steals' => 1],
            'BB-004' => ['Points' => 19, 'Rebounds' => 11, 'Assists' => 1],
        ], $coach2);

        $ahly = $complete($vbSenior, 'Al Ahly', -10, 'home', 3, 1, ['VB-001', 'VB-002', 'VB-003'], $coach2);
        $record($ahly, 'Volleyball', [
            'VB-001' => ['Points' => 6, 'Aces' => 2],
            'VB-002' => ['Points' => 1],
            'VB-003' => ['Points' => 21, 'Blocks' => 4, 'Aces' => 1],
        ], $coach2);
    }

    /** UC-06 coach and staff records; three are linked to user accounts. */
    private function staffRecords(): void
    {
        if (StaffMember::exists()) {
            return;
        }
        $admin = User::where('email', 'admin@club.test')->value('id');
        $user = fn (string $email) => User::where('email', $email)->value('id');

        $records = [
            ['Karim Coach', 'karim.coach@club.test', '+20 100 111 2233', 'Head coach', 'Football (youth)', $user('coach@club.test'), true],
            ['Yara Coach', 'yara.coach@club.test', '+20 101 222 3344', 'Head coach', 'Basketball and volleyball', $user('coach2@club.test'), true],
            ['Omar Staff', 'omar.staff@club.test', '+20 102 333 4455', 'Team administrator', 'Fixtures and registration', $user('staff@club.test'), true],
            ['Dr. Heba Samy', 'heba.samy@club.test', '+20 109 444 5566', 'Physiotherapist', 'Sports injuries', null, true],
            ['Tamer Fawzy', 'tamer.fawzy@club.test', null, 'Fitness coach', 'Strength and conditioning', null, true],
            ['Nadia Hamdy', 'nadia.hamdy@club.test', '+20 111 555 6677', 'Assistant coach', 'Goalkeeping', null, false],
        ];
        foreach ($records as [$name, $email, $phone, $role, $specialty, $userId, $active]) {
            StaffMember::create([
                'full_name' => $name, 'email' => $email, 'phone' => $phone, 'role_title' => $role,
                'specialty' => $specialty, 'user_id' => $userId, 'is_active' => $active,
                'created_by' => $admin, 'updated_by' => $admin,
            ]);
        }
    }
}
