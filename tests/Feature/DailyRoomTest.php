<?php
namespace Tests\Feature;
use App\Services\DailyRoom;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
// The room of the day: "daily-YYYY-MM-DD" scores, its own board, and nothing added to the campaign total.
class DailyRoomTest extends TestCase
{
    use RefreshDatabase;
    private function player(string $name): string { return $this->postJson('/api/v1/players', ['name' => $name])->assertCreated()->json('token'); }
    private function submit(string $token, array $scores)
    {
        return $this->postJson('/api/v1/scores', ['game_version' => '0.259.0', 'scores' => $scores], ['Authorization' => 'Bearer '.$token]);
    }
    protected function tearDown(): void { Carbon::setTestNow(); CarbonImmutable::setTestNow(); parent::tearDown(); }

    public function test_days_map_to_rooms_two_to_nine_and_cycle_every_64_days(): void
    {
        // These match SpaceDaily.Room in the game (checked by its campaign suite).
        $this->assertSame('cinder-02', DailyRoom::room('daily-2026-12-01'));
        $this->assertSame('daphnis-07', DailyRoom::room('daily-2026-12-02'));
        $this->assertSame(DailyRoom::room('daily-2026-12-01'), DailyRoom::room('daily-2027-02-03'));
        $this->assertCount(64, array_unique(array_map(fn ($d) => DailyRoom::room('daily-'.CarbonImmutable::parse('2026-12-01')->addDays($d)->format('Y-m-d')), range(0, 63))));
        $this->assertNull(DailyRoom::room('daily-2026-11-30'));
        $this->assertNull(DailyRoom::room('daily-2026-02-30'));
        $this->assertNull(DailyRoom::room('cinder-02'));
    }

    public function test_todays_room_takes_standard_scores_under_its_rooms_ceiling_and_has_its_own_board(): void
    {
        Carbon::setTestNow('2026-12-21 12:00:00'); CarbonImmutable::setTestNow('2026-12-21 12:00:00');
        $key = 'daily-2026-12-21';
        $ceiling = config('leaderboard.rooms')[DailyRoom::room($key)];
        $fern = $this->player('Fern');
        $this->submit($fern, [
            ['room' => $key, 'difficulty' => 'standard', 'score' => 400, 'stars' => 2],
            ['room' => 'cinder-02', 'difficulty' => 'standard', 'score' => 300, 'stars' => 1],
        ])->assertOk()->assertJsonPath('accepted', 2);
        $this->submit($fern, [['room' => $key, 'difficulty' => 'expert', 'score' => 450, 'stars' => 2]])->assertOk()->assertJsonPath('rejected', [$key]);
        $this->submit($fern, [['room' => $key, 'difficulty' => 'standard', 'score' => $ceiling + 1, 'stars' => 3]])->assertOk()->assertJsonPath('rejected', [$key]);
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/leaderboards/$key")->assertOk()->assertJsonPath('data.0.score', 400);
        $this->getJson('/api/v1/leaderboards/overall')->assertOk()->assertJsonPath('data.0.score', 300);
    }

    public function test_the_standard_version_has_its_own_board(): void
    {
        Carbon::setTestNow('2026-12-21 12:00:00'); CarbonImmutable::setTestNow('2026-12-21 12:00:00');
        $expert = 'daily-2026-12-21'; $standard = $expert.DailyRoom::STANDARD;
        $this->assertSame(DailyRoom::room($expert), DailyRoom::room($standard));
        $this->assertNull(DailyRoom::room($expert.'-cruise'));
        $this->assertNull(DailyRoom::room($standard."\n"));
        $ceiling = config('leaderboard.rooms')[DailyRoom::room($expert)];
        $fern = $this->player('Fern');
        $this->submit($fern, [
            ['room' => $expert, 'difficulty' => 'standard', 'score' => 200, 'stars' => 1],
            ['room' => $standard, 'difficulty' => 'standard', 'score' => 400, 'stars' => 2],
        ])->assertOk()->assertJsonPath('accepted', 2);
        $this->submit($fern, [['room' => $standard, 'difficulty' => 'standard', 'score' => $ceiling + 1, 'stars' => 3]])->assertOk()->assertJsonPath('rejected', [$standard]);
        $this->submit($fern, [['room' => 'daily-2026-12-19-standard', 'difficulty' => 'standard', 'score' => 10, 'stars' => 1]])->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/leaderboards/$expert")->assertOk()->assertJsonPath('data.0.score', 200);
        $this->getJson("/api/v1/leaderboards/$standard")->assertOk()->assertJsonPath('data.0.score', 400)->assertJsonPath('players', 1);
        $this->getJson('/api/v1/leaderboards/overall')->assertOk()->assertJsonPath('players', 0);
        $this->getJson('/api/v1/leaderboards/daily-2026-09-01-standard')->assertNotFound();
    }

    public function test_old_and_future_days_are_closed(): void
    {
        Carbon::setTestNow('2026-12-21 12:00:00'); CarbonImmutable::setTestNow('2026-12-21 12:00:00');
        $fern = $this->player('Fern');
        $this->submit($fern, [['room' => 'daily-2026-12-19', 'difficulty' => 'standard', 'score' => 10, 'stars' => 1]])->assertUnprocessable();
        $this->submit($fern, [['room' => 'daily-2026-12-23', 'difficulty' => 'standard', 'score' => 10, 'stars' => 1]])->assertUnprocessable();
        $this->submit($fern, [['room' => 'daily-2026-12-22', 'difficulty' => 'standard', 'score' => 10, 'stars' => 1]])->assertOk();
        $this->getJson('/api/v1/leaderboards/daily-2026-12-19')->assertOk();
        $this->getJson('/api/v1/leaderboards/daily-2026-09-01')->assertNotFound();
    }
}
