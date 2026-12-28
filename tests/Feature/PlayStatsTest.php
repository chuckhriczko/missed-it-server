<?php
namespace Tests\Feature;
use App\Models\PlayStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
// Play notes on POST /api/v1/logs are kept in play_stats, and `stats:rooms` reports them hardest first.
class PlayStatsTest extends TestCase
{
    use RefreshDatabase;
    private function play(string $room, string $outcome, array $extra = [], string $env = 'production'): void
    {
        $this->postJson('/api/v1/logs', ['environment' => $env, 'context' => ['version' => '0.259.0', 'device' => 'Pixel 7'],
            'entries' => [['severity' => 'notice', 'section' => 'Play', 'message' => "$room $outcome",
                'context' => ['room' => $room, 'outcome' => $outcome] + $extra + ['difficulty' => 'standard', 'launches' => 4, 'misses' => 3, 'retries' => 1, 'hints' => 0, 'kit' => false, 'seconds' => 90]]]])->assertAccepted();
    }
    public function test_play_notes_are_kept_without_device_or_player(): void
    {
        Http::fake();
        $this->play('ring-04', 'cleared', ['stars' => 2, 'score' => 4100]);
        $stat = PlayStat::sole();
        $this->assertSame(['ring-04', 'cleared', 'standard', 4, 3, 2, 4100, '0.259.0'], [$stat->room, $stat->outcome, $stat->difficulty, $stat->launches, $stat->misses, $stat->stars, $stat->score, $stat->game_version]);
        $this->assertStringNotContainsString('Pixel', json_encode($stat->toArray()));
    }
    public function test_other_sections_and_malformed_play_notes_are_not_kept(): void
    {
        Http::fake();
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'notice', 'section' => 'Leaderboard', 'message' => 'x', 'context' => ['room' => 'ring-04', 'outcome' => 'cleared', 'difficulty' => 'standard']]]])->assertAccepted();
        $this->play('../etc', 'cleared');
        $this->play('ring-04', 'won');
        $this->assertSame(0, PlayStat::count());
    }
    public function test_an_away_note_without_a_back_counts_as_a_quit(): void
    {
        Http::fake();
        $this->play('cinder-01', 'cleared', ['stars' => 3]);
        $this->play('cinder-01', 'away', ['hints' => 1]);
        $this->play('cinder-01', 'away');
        $this->play('cinder-01', 'back');
        $this->play('cinder-02', 'away');
        $this->play('cinder-02', 'back');
        $this->play('cinder-03', 'away');
        $this->assertSame(7, PlayStat::count());
        $rows = \App\Console\Commands\StatsRooms::report(PlayStat::all());
        // Cinder 02 is still being played: nobody has finished or quit there yet.
        $this->assertSame([['cinder-03', 1, 0, 1, 0], ['cinder-01', 2, 1, 1, 50]], array_map(fn ($r) => [$r['room'], $r['visits'], $r['clears'], $r['quits'], $r['clear_rate']], $rows));
        $this->assertSame([4.0, 3.0, 0], [$rows[1]['launches_per_clear'], $rows[1]['misses_per_clear'], $rows[1]['hint_rate']]);
        $this->artisan('stats:rooms')->assertSuccessful();
    }
    public function test_a_back_only_cancels_its_own_away(): void
    {
        Http::fake();
        // Cinder 01: away before the cutoff and back after it, but another player quit in between. Cinder 02: back overtook
        // its away. Cinder 03: an old quit. Cinder 04: a back whose away was lost doesn't hide someone else's quit.
        $this->travel(-40)->days(); $this->play('cinder-01', 'away'); $this->play('cinder-03', 'away');
        $this->travelBack(); $this->play('cinder-01', 'away', ['launches' => 2, 'seconds' => 20]); $this->play('cinder-01', 'back', ['seconds' => 91]);
        $this->play('cinder-04', 'away', ['misses' => 1]); $this->play('cinder-04', 'back');
        $this->play('cinder-02', 'back', ['seconds' => 89]); $this->play('cinder-02', 'away'); $this->play('cinder-02', 'left');
        $rows = \App\Console\Commands\StatsRooms::report(PlayStat::orderBy('id')->get(), now()->subDays(30));
        $quits = array_column($rows, 'quits', 'room'); ksort($quits);
        $this->assertSame(['cinder-01' => 1, 'cinder-02' => 0, 'cinder-04' => 1], $quits);
        $this->artisan('stats:rooms', ['--json' => true])->expectsOutputToContain('"room": "cinder-01"')->doesntExpectOutputToContain('cinder-03')->assertSuccessful();
    }
    public function test_stats_rooms_lists_the_hardest_room_first_and_skips_dev_builds(): void
    {
        Http::fake();
        $this->play('cinder-01', 'cleared', ['stars' => 3]);
        $this->play('ring-04', 'left');
        $this->play('ring-04', 'left');
        $this->play('ring-04', 'cleared', ['stars' => 1, 'launches' => 12]);
        $this->play('earth-09', 'left', [], 'development');
        $this->artisan('stats:rooms', ['--json' => true])->expectsOutputToContain('"room": "ring-04"')->doesntExpectOutputToContain('earth-09')->assertSuccessful();
        $rows = \App\Console\Commands\StatsRooms::report(PlayStat::where('environment', 'production')->get());
        $this->assertSame(['ring-04', 'cinder-01'], array_column($rows, 'room'));
        $this->assertSame([33, 20.0], [$rows[0]['clear_rate'], $rows[0]['launches_per_clear']]);
    }
}
