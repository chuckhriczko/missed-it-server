<?php
namespace Tests\Feature;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class LeaderboardApiTest extends TestCase
{
    use RefreshDatabase;
    private function bearer(string $token): array { return ['Authorization' => 'Bearer '.$token]; }
    private function player(string $name): string { return $this->postJson('/api/v1/players', ['name' => $name])->assertCreated()->json('token'); }
    private function submit(string $token, array $scores)
    {
        return $this->postJson('/api/v1/scores', ['game_version' => '0.227.0', 'scores' => $scores], $this->bearer($token));
    }
    private function forget(): void { $this->app['auth']->forgetGuards(); }

    public function test_a_player_submits_bests_and_tops_the_board(): void
    {
        $fern = $this->player('Fern');
        $this->submit($fern, [
            ['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 300, 'stars' => 2],
            ['room' => 'cinder-02', 'difficulty' => 'expert', 'score' => 500, 'stars' => 3],
        ])->assertOk()->assertJsonPath('accepted', 2)->assertJsonPath('rejected', []);
        $this->forget();
        $this->getJson('/api/v1/leaderboards/overall')->assertOk()
            ->assertJsonPath('players', 1)->assertJsonPath('data.0.name', 'Fern')->assertJsonPath('data.0.score', 800)->assertJsonPath('data.0.rooms', 2)
            ->assertJsonPath('me', null);
    }

    public function test_only_the_best_result_per_room_is_kept(): void
    {
        $fern = $this->player('Fern');
        $this->submit($fern, [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 400, 'stars' => 2]])->assertOk();
        $this->submit($fern, [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 250, 'stars' => 3]])->assertOk();
        $best = Score::sole();
        $this->assertSame(400, $best->score);
        $this->assertSame(3, $best->stars);
    }

    public function test_ranked_combines_standard_and_expert_and_cruise_is_separate(): void
    {
        $fern = $this->player('Fern');
        $this->submit($fern, [
            ['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 300, 'stars' => 2],
            ['room' => 'cinder-01', 'difficulty' => 'expert', 'score' => 450, 'stars' => 3],
            ['room' => 'cinder-01', 'difficulty' => 'cruise', 'score' => 600, 'stars' => 3],
        ])->assertOk();
        $this->forget();
        $this->getJson('/api/v1/leaderboards/cinder-01')->assertJsonPath('data.0.score', 450);
        $this->getJson('/api/v1/leaderboards/cinder-01?field=cruise')->assertJsonPath('data.0.score', 600);
        $this->getJson('/api/v1/leaderboards/overall?field=nope')->assertNotFound();
    }

    public function test_chapter_boards_only_count_that_chapter(): void
    {
        $fern = $this->player('Fern');
        $this->submit($fern, [
            ['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 300, 'stars' => 2],
            ['room' => 'ring-01', 'difficulty' => 'standard', 'score' => 200, 'stars' => 1],
        ])->assertOk();
        $this->forget();
        $this->getJson('/api/v1/leaderboards/cinder')->assertJsonPath('data.0.score', 300);
        $this->getJson('/api/v1/leaderboards/ring')->assertJsonPath('data.0.score', 200);
        $this->getJson('/api/v1/leaderboards/overall')->assertJsonPath('data.0.score', 500);
        $this->getJson('/api/v1/leaderboards/pluto')->assertNotFound();
    }

    public function test_the_signed_in_player_sees_their_own_rank(): void
    {
        $fern = $this->player('Fern');
        $moss = $this->player('Moss');
        $this->submit($fern, [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 500, 'stars' => 3]])->assertOk();
        $this->forget();
        $this->submit($moss, [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 300, 'stars' => 2]])->assertOk();
        $this->forget();
        $this->getJson('/api/v1/leaderboards/overall?limit=1', $this->bearer($moss))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Fern')
            ->assertJsonPath('me.rank', 2)->assertJsonPath('me.score', 300)->assertJsonPath('players', 2);
    }

    public function test_tied_players_share_a_rank_on_a_room_board_only(): void
    {
        $tokens = [];
        foreach (['Fern' => 500, 'Moss' => 450, 'Reed' => 450, 'Sage' => 300] as $name => $score) {
            $tokens[$name] = $this->player($name);
            $this->submit($tokens[$name], [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => $score, 'stars' => 2]])->assertOk();
            $this->forget();
            $this->travel(1)->minutes();
        }
        $room = $this->getJson('/api/v1/leaderboards/cinder-01', $this->bearer($tokens['Reed']))->assertOk()
            ->assertJsonPath('me.rank', 2)->assertJsonPath('me.next', ['rank' => 1, 'score' => 500]);
        $this->assertSame([1, 2, 2, 4], array_column($room->json('data'), 'rank'));
        $this->forget();
        $this->getJson('/api/v1/leaderboards/cinder-01', $this->bearer($tokens['Sage']))->assertJsonPath('me.rank', 4)->assertJsonPath('me.next', ['rank' => 2, 'score' => 450]);
        $this->forget();
        $this->getJson('/api/v1/leaderboards/cinder-01', $this->bearer($tokens['Fern']))->assertJsonPath('me.rank', 1)->assertJsonPath('me.next', null);
        $this->forget();
        $overall = $this->getJson('/api/v1/leaderboards/overall', $this->bearer($tokens['Reed']))->assertJsonPath('me.rank', 3)->assertJsonMissingPath('me.next');
        $this->assertSame([1, 2, 3, 4], array_column($overall->json('data'), 'rank'));
    }

    public function test_impossible_and_unknown_scores_are_refused(): void
    {
        $fern = $this->player('Fern');
        $ceiling = config('leaderboard.rooms')['cinder-01'];
        $this->submit($fern, [
            ['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => $ceiling + 1, 'stars' => 3],
            ['room' => 'cinder-02', 'difficulty' => 'standard', 'score' => 100, 'stars' => 1],
        ])->assertOk()->assertJsonPath('accepted', 1)->assertJsonPath('rejected', ['cinder-01']);
        $this->submit($fern, [['room' => 'pluto-01', 'difficulty' => 'standard', 'score' => 1, 'stars' => 1]])->assertUnprocessable();
        $this->submit($fern, [['room' => 'cinder-01', 'difficulty' => 'easy', 'score' => 1, 'stars' => 1]])->assertUnprocessable();
        $this->submit($fern, [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 1, 'stars' => 4]])->assertUnprocessable();
        $this->assertSame(1, Score::count());
    }

    // A well-timed Kick reached 4,400 in the first room while its ceiling was 1,500, so real scores were refused.
    public function test_a_first_room_score_from_a_well_timed_kick_is_kept(): void
    {
        $this->submit($this->player('Fern'), [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 4400, 'stars' => 3]])
            ->assertOk()->assertJsonPath('accepted', 1)->assertJsonPath('rejected', []);
        $this->assertGreaterThanOrEqual(15000, min(config('leaderboard.rooms')));
    }

    public function test_submitting_needs_a_player_token(): void
    {
        $this->postJson('/api/v1/scores', ['scores' => [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 1, 'stars' => 1]]])->assertUnauthorized();
    }

    public function test_hidden_players_keep_scores_but_leave_the_board(): void
    {
        $fern = $this->player('Fern');
        $this->submit($fern, [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 300, 'stars' => 2]])->assertOk();
        $this->forget();
        $this->artisan('board:hide', ['player' => 'Fern'])->assertSuccessful();
        $this->getJson('/api/v1/leaderboards/overall')->assertJsonPath('players', 0)->assertJsonCount(0, 'data');
        $this->artisan('board:hide', ['player' => 'Fern', '--show' => true])->assertSuccessful();
        $this->getJson('/api/v1/leaderboards/overall')->assertJsonPath('data.0.name', 'Fern');
        $this->assertSame(1, Score::count());
    }

    public function test_blocked_names_are_refused(): void
    {
        $word = config('leaderboard.blocked_names')[0];
        $this->postJson('/api/v1/players', ['name' => 'x'.strtoupper($word).'x'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/players', ['name' => 'Fern'])->assertCreated();
    }

    public function test_a_player_can_refresh_their_token_and_keep_their_scores(): void
    {
        $fern = $this->player('Fern');
        $this->submit($fern, [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 300, 'stars' => 2]])->assertOk();
        $this->travel(1700)->days();
        $reply = $this->postJson('/api/v1/me/token', [], $this->bearer($fern))->assertOk()->assertJsonPath('name', 'Fern')->assertJsonPath('token', $fern);
        $this->assertSame(now()->addDays(1825)->toIso8601String(), $reply->json('expires_at'));
        // Past the day the first token would have ended, and past the nightly pruning.
        $this->travel(1000)->days();
        $this->artisan('sanctum:prune-expired --hours=24')->assertSuccessful();
        $this->forget();
        $this->getJson('/api/v1/leaderboards/overall', $this->bearer($fern))->assertJsonPath('me.rank', 1);
        $this->assertSame(1, User::count());
        $this->travel(826)->days();
        $this->forget();
        $this->postJson('/api/v1/me/token', [], $this->bearer($fern))->assertUnauthorized();
    }

    public function test_players_from_before_keep_their_name_after_90_days_and_website_tokens_still_end(): void
    {
        $fern = $this->player('Fern');
        \Illuminate\Support\Facades\DB::table('personal_access_tokens')->update(['expires_at' => now()->addDays(90)]);
        $site = app(\App\Services\GameTokens::class)->issue(User::factory()->create(), 'Laptop')->plainTextToken;
        $this->travel(80)->days();
        (require database_path('migrations/2026_12_29_000001_extend_player_tokens.php'))->up();
        $this->travel(400)->days();
        $this->artisan('sanctum:prune-expired --hours=24')->assertSuccessful();
        $this->forget();
        $this->getJson('/api/v1/me', $this->bearer($fern))->assertOk();
        $this->forget();
        $this->getJson('/api/v1/me', $this->bearer($site))->assertUnauthorized();
    }

    // The reply can get lost, and Android's backup can put one token on two phones: neither may cost a player their name.
    public function test_refreshing_never_locks_out_a_phone_that_still_holds_the_token(): void
    {
        $fern = $this->player('Fern');
        $this->travel(65)->days();
        for ($phone = 0; $phone < 12; $phone++) {
            $this->forget();
            $this->postJson('/api/v1/me/token', [], $this->bearer($fern))->assertOk()->assertJsonPath('token', $fern);
            $this->travel(1)->minutes();
        }
        $this->forget();
        $this->submit($fern, [['room' => 'cinder-01', 'difficulty' => 'standard', 'score' => 300, 'stars' => 2]])->assertOk();
        $this->forget();
        $this->patchJson('/api/v1/me', ['name' => 'Fern Two'], $this->bearer($fern))->assertOk();
        $this->assertSame(1, User::sole()->tokens()->count());
    }
}
