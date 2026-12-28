<?php
namespace Tests\Feature;
use App\Models\Puzzle;
use App\Models\User;
use App\Services\PublishPuzzle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
// What the 2026-12-24 security review found: names, floods of refused requests, odd input and stored puzzles.
class AbuseLimitsTest extends TestCase
{
    use RefreshDatabase;
    private function raw(array $changes = []): string { return json_encode($changes + json_decode(file_get_contents(base_path('tests/Fixtures/pull.json')), true)); }
    private function bearer(User $user): array { return ['Authorization' => 'Bearer '.$user->createToken('Game', ['puzzles:write'], now()->addDay())->plainTextToken]; }
    private function form(string $name, string $email): array { return ['name' => $name, 'email' => $email, 'password' => 'a-long-test-password', 'password_confirmation' => 'a-long-test-password']; }

    public function test_the_website_and_the_game_refuse_the_same_names(): void
    {
        foreach (['Sh1t Pilot', "Two\nLines", "Turned\u{202E}Around", "\u{200B}", "Hidden\u{0007}Bell"] as $i => $name) {
            $this->post('/register', $this->form($name, "p$i@example.com"))->assertSessionHasErrors('name');
            $this->travel(2)->minutes();
            $this->postJson('/api/v1/players', ['name' => $name])->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->assertSame(0, User::count());
    }

    public function test_ordinary_names_from_anywhere_are_kept(): void
    {
        foreach (['Zoë O\'Brien', 'Кеплер', '月のうさぎ', 'مريم', '👩‍🚀 Nova', '7'] as $name) {
            $this->postJson('/api/v1/players', ['name' => $name])->assertCreated()->assertJsonPath('name', $name);
            $this->travel(2)->minutes();
        }
    }

    public function test_website_accounts_have_a_daily_limit(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/register', $this->form("Gardener $i", "g$i@example.com"))->assertRedirect();
            Auth::logout();
            $this->travel(1)->minutes();
        }
        $this->post('/register', $this->form('One more', 'more@example.com'))->assertTooManyRequests();
        $this->assertSame(20, User::count());
    }

    public function test_a_flood_of_refused_requests_is_logged_once(): void
    {
        Log::spy();
        for ($i = 0; $i < 3; $i++) $this->postJson('/api/v1/players', ['name' => "P$i"])->assertCreated();
        for ($i = 0; $i < 10; $i++) $this->postJson('/api/v1/players', ['name' => 'More'])->assertTooManyRequests();
        Log::shouldHaveReceived('notice')->once();
        $this->travel(2)->minutes();
        for ($i = 0; $i < 4; $i++) $last = $this->postJson('/api/v1/players', ['name' => "Q$i"]);
        $last->assertTooManyRequests();
        Log::shouldHaveReceived('notice')->twice();
    }

    public function test_lists_where_text_belongs_are_refused_without_an_error(): void
    {
        $this->getJson('/api/v1/leaderboards/overall?field[]=ranked')->assertNotFound();
        $this->postJson('/api/v1/scores', ['scores' => [['room' => ['cinder-01'], 'difficulty' => 'standard', 'score' => 10, 'stars' => 1]]], $this->bearer(User::factory()->create()))
            ->assertUnprocessable()->assertJsonValidationErrors('scores.0.room');
    }

    public function test_a_board_with_the_players_own_place_is_not_shared_by_caches(): void
    {
        $this->assertStringContainsString('public', $this->getJson('/api/v1/leaderboards/overall')->assertOk()->headers->get('Cache-Control'));
        $mine = $this->getJson('/api/v1/leaderboards/overall', $this->bearer(User::factory()->create()))->assertOk()->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $mine);
        $this->assertStringNotContainsString('public', $mine);
    }

    public function test_one_creator_can_keep_fifty_puzzles(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < PublishPuzzle::LIMIT; $i++) app(PublishPuzzle::class)->publish($user, $this->raw(['Title' => "Puzzle $i"]), 'gentle', null);
        $headers = $this->bearer($user);
        $this->postJson('/api/v1/puzzles', ['puzzle_json' => $this->raw(['Title' => 'One more']), 'difficulty' => 'gentle'], $headers)->assertUnprocessable()->assertJsonValidationErrors('puzzle_json');
        $this->postJson('/api/v1/puzzles', ['puzzle_json' => $this->raw(['Title' => 'Puzzle 3']), 'difficulty' => 'gentle'], $headers)->assertOk();
        Puzzle::where('title', 'Puzzle 3')->delete();
        $this->postJson('/api/v1/puzzles', ['puzzle_json' => $this->raw(['Title' => 'One more']), 'difficulty' => 'gentle'], $headers)->assertCreated();
    }

    public function test_two_uploads_at_once_cannot_share_the_last_place(): void
    {
        Sleep::fake(syncWithCarbon: true);
        $user = User::factory()->create();
        $publish = fn (string $title) => app(PublishPuzzle::class)->publish($user, $this->raw(['Title' => $title]), 'gentle', null);
        for ($i = 1; $i < PublishPuzzle::LIMIT; $i++) $publish("Puzzle $i");
        // The second upload arrives after the first was counted and before it is saved.
        $refused = false;
        Puzzle::creating(function (Puzzle $puzzle) use ($publish, &$refused) {
            if ($puzzle->title !== 'First') return;
            try { $publish('Second'); } catch (ValidationException) { $refused = true; }
        });
        $publish('First');
        $this->assertTrue($refused);
        $this->assertSame(PublishPuzzle::LIMIT, Puzzle::count());
    }

    public function test_the_parts_kept_unchecked_have_a_size_limit(): void
    {
        $headers = $this->bearer(User::factory()->create());
        $this->postJson('/api/v1/puzzles', ['puzzle_json' => $this->raw(['Gift' => ['Name' => str_repeat('x', 9000)]]), 'difficulty' => 'gentle'], $headers)->assertUnprocessable();
        $this->postJson('/api/v1/puzzles', ['puzzle_json' => $this->raw(['Gift' => ['Name' => 'Small']]), 'difficulty' => 'gentle'], $headers)->assertCreated();
    }
}
