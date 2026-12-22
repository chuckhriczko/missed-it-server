<?php
namespace Tests\Feature;
use App\Models\PlayStat;
use App\Models\PlayStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
// Step notes on POST /api/v1/logs are kept in play_steps, and `stats:steps` counts them in the order players meet them.
class PlayStepsTest extends TestCase
{
    use RefreshDatabase;
    private function note(string $section, array $context, string $env = 'production'): void
    {
        $this->postJson('/api/v1/logs', ['environment' => $env, 'context' => ['version' => '0.268.0', 'device' => 'Pixel 7'],
            'entries' => [['severity' => 'notice', 'section' => $section, 'message' => 'x', 'context' => $context]]])->assertAccepted();
    }
    public function test_steps_are_kept_without_device_or_player(): void
    {
        Http::fake();
        $this->note('Step', ['step' => 'vesta_done', 'difficulty' => 'standard', 'rooms' => 9, 'stars' => 17]);
        $step = PlayStep::sole();
        $this->assertSame(['vesta_done', 'standard', 9, 17, '0.268.0'], [$step->step, $step->difficulty, $step->rooms, $step->stars, $step->game_version]);
        $this->assertStringNotContainsString('Pixel', json_encode($step->toArray()));
    }
    public function test_unknown_steps_and_other_sections_are_not_kept(): void
    {
        Http::fake();
        $this->note('Step', ['step' => 'made_up']);
        $this->note('Step', ['rooms' => 3]);
        $this->note('Leaderboard', ['step' => 'started']);
        $this->assertSame(0, PlayStep::count());
        $this->assertSame(0, PlayStat::count());
    }
    public function test_stats_steps_counts_installs_and_skips_dev_builds(): void
    {
        Http::fake();
        foreach ([1, 2, 3] as $_) $this->note('Step', ['step' => 'started']);
        $this->note('Step', ['step' => 'first_clear']);
        $this->note('Step', ['step' => 'unlock_bought'], 'development');
        $this->artisan('stats:steps')->expectsTable(['step', 'what', 'installs'], collect(PlayStep::STEPS)->map(fn ($what, $step) => [$step, $what, ['started' => 3, 'first_clear' => 1][$step] ?? 0])->values()->all())->assertSuccessful();
    }
    // The Standard room of the day and Titan's spare gate were dropped before 2026-12-21: their keys didn't match.
    public function test_every_bonus_room_key_is_kept(): void
    {
        Http::fake();
        $keys = ['daily-2026-12-21', 'daily-2026-12-21-standard', 'ring-plate', 'wormhole-gate', 'earth-challenge'];
        foreach ($keys as $room) $this->note('Play', ['room' => $room, 'outcome' => 'cleared', 'difficulty' => 'standard', 'launches' => 2]);
        $this->assertSame($keys, PlayStat::orderBy('id')->pluck('room')->all());
    }
}
