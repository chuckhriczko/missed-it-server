<?php
namespace Tests\Feature;
use App\Logging\ExceptionReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;
// POST /api/v1/logs and the server's own channels (Exceptions, Server, section tags on the app channel).
class GameLogsTest extends TestCase
{
    use RefreshDatabase;
    private function configure(array $extra = []): void
    {
        config(['services.logalyzer.url' => 'https://logalyzer.test', 'services.logalyzer.token' => 'tok_test', 'services.logalyzer.environment' => 'production'] + $extra);
        Http::fake(['logalyzer.test/*' => Http::response(['status' => 'accepted'], 202), 'heartbeat.test/*' => Http::response('ok')]);
    }
    private function body(array $overrides = []): array
    {
        return array_replace_recursive([
            'environment' => 'production',
            'context' => ['version' => '0.229.0', 'platform' => 'Android', 'device' => 'Pixel 7', 'scene' => 'Space Earth 3'],
            'entries' => [['severity' => 'notice', 'message' => 'Leaderboard refused scores', 'section' => 'Leaderboard', 'occurred_at' => now()->subMinute()->toIso8601String(),
                'context' => ['code' => 422, 'rooms' => 2, 'retried' => false]]],
        ], $overrides);
    }
    private function player(string $name = 'Fern'): string
    {
        return $this->postJson('/api/v1/players', ['name' => $name])->assertCreated()->json('token');
    }

    public function test_game_logs_reach_the_frontend_channel_with_the_player_id(): void
    {
        $this->configure();
        $this->withoutDefer();
        $token = $this->player();
        $id = \App\Models\User::where('name', 'Fern')->value('id');
        $this->withToken($token)->postJson('/api/v1/logs', $this->body())->assertAccepted()->assertJson(['accepted' => 1, 'forwarded' => true]);
        Http::assertSent(function (Sent $r) use ($id) {
            $e = $r['entries'][0] ?? null;
            return $r->url() === 'https://logalyzer.test/api/ingest/entries' && $r->hasHeader('Authorization', 'Bearer tok_test')
                && $r['log_name'] === 'Nearly Home Frontend' && $r['log_type'] === 'godot' && $r['environment'] === 'production'
                && $e['severity'] === 'notice' && $e['section'] === 'Leaderboard' && $e['message'] === 'Leaderboard refused scores'
                && $e['context']['version'] === '0.229.0' && $e['context']['code'] === 422 && $e['context']['retried'] === false
                && $e['context']['player_id'] === $id && $id !== null;
        });
    }

    public function test_game_logs_work_without_a_player_and_never_send_the_address(): void
    {
        $this->configure();
        $this->withoutDefer();
        $this->postJson('/api/v1/logs', $this->body(), ['REMOTE_ADDR' => '203.0.113.9'])->assertAccepted();
        Http::assertSent(function (Sent $r) {
            $e = $r['entries'][0];
            return !array_key_exists('player_id', $e['context']) && !str_contains(json_encode($r->data()), '203.0.113.9') && $e['section'] === 'Leaderboard';
        });
    }

    public function test_sensitive_context_and_text_are_stripped(): void
    {
        $this->configure();
        $this->withoutDefer();
        $this->postJson('/api/v1/logs', $this->body(['context' => ['ip' => '198.51.100.4'], 'entries' => [[
            'message' => 'Join failed for fern@example.com with Bearer 12|abcdefghijklmnopqrstuvwxyz0123456789 from 198.51.100.4',
            'context' => ['player_token' => 'abc', 'email' => 'x@y.z', 'device_id' => 'D1', 'ip_address' => '1.2.3.4', 'note' => 'mail me at a@b.co', 'room' => '03.04'],
        ]]]))->assertAccepted();
        Http::assertSent(function (Sent $r) {
            $e = $r['entries'][0]; $json = json_encode($r->data());
            return $e['message'] === 'Join failed for [email] with Bearer [token] from [ip]'
                && array_intersect(array_keys($e['context']), ['player_token', 'email', 'device_id', 'ip_address', 'ip']) === []
                && $e['context']['note'] === 'mail me at [email]' && $e['context']['room'] === '03.04'
                && !str_contains($json, '198.51.100.4') && !str_contains($json, 'abcdefghij') && !str_contains($json, 'D1');
        });
    }

    public function test_game_logs_are_validated(): void
    {
        $this->configure();
        $entry = fn (array $e) => $this->body(['entries' => [$e + ['severity' => 'error', 'message' => 'Boom']]]);
        $this->postJson('/api/v1/logs', $this->body(['channel' => 'exceptions']))->assertUnprocessable()->assertJsonValidationErrors('channel');
        $this->postJson('/api/v1/logs', $this->body(['channel' => 'frontend']))->assertAccepted();
        $this->postJson('/api/v1/logs', $this->body(['environment' => 'staging']))->assertUnprocessable();
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'debug', 'message' => 'x']]])->assertUnprocessable();
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'error', 'message' => str_repeat('x', 1001)]]])->assertUnprocessable();
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => array_fill(0, 21, ['severity' => 'info', 'message' => 'x'])])->assertUnprocessable();
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'info', 'message' => 'x', 'section' => '<script>']]])->assertUnprocessable();
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'info', 'message' => 'x', 'context' => ['Bad Key' => 1]]]])->assertUnprocessable();
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'info', 'message' => 'x', 'context' => ['nested' => ['a' => 1]]]]])->assertUnprocessable();
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'info', 'message' => 'x', 'context' => ['long' => str_repeat('y', 201)]]]])->assertUnprocessable();
        $wide = []; for ($i = 0; $i < 13; $i++) $wide["k$i"] = $i;
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'info', 'message' => 'x', 'context' => $wide]]])->assertUnprocessable();
        $big = []; for ($i = 0; $i < 12; $i++) $big["k$i"] = str_repeat('z', 190);
        $this->postJson('/api/v1/logs', ['environment' => 'production', 'entries' => [['severity' => 'info', 'message' => 'x', 'context' => $big]]])->assertUnprocessable();
    }

    public function test_device_clock_mistakes_are_replaced_with_the_time_received(): void
    {
        $this->configure();
        $this->withoutDefer();
        $this->postJson('/api/v1/logs', $this->body(['entries' => [['occurred_at' => now()->addDay()->toIso8601String()]]]))->assertAccepted();
        Http::assertSent(fn (Sent $r) => abs(strtotime($r['entries'][0]['occurred_at']) - time()) < 60);
    }

    public function test_logs_are_accepted_but_not_sent_without_logalyzer(): void
    {
        Http::fake();
        $this->withoutDefer();
        $this->postJson('/api/v1/logs', $this->body())->assertAccepted()->assertJson(['forwarded' => false]);
        Http::assertNothingSent();
    }

    public function test_game_logs_are_rate_limited_per_player_and_per_address(): void
    {
        $this->configure();
        Log::spy();
        $token = $this->player();
        for ($i = 0; $i < 6; $i++) $this->withToken($token)->postJson('/api/v1/logs', $this->body())->assertAccepted();
        $this->withToken($token)->postJson('/api/v1/logs', $this->body())->assertTooManyRequests();
        Log::shouldHaveReceived('notice')->with('Game logs rate-limited', ['route' => 'POST api/v1/logs', 'section' => 'Rate limit']);
        // Anonymous: 12 a minute per address (the player's 6 count toward it, and so does the refused one).
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $sent = 6;
        while ($sent < 12) { $this->postJson('/api/v1/logs', $this->body())->assertAccepted(); $sent++; }
        $this->postJson('/api/v1/logs', $this->body())->assertTooManyRequests();
    }

    public function test_exceptions_go_to_their_own_channel_with_the_route_but_not_the_address(): void
    {
        $this->configure();
        Route::get('/api/v1/boom-test', fn () => throw new RuntimeException('Disk full for fern@example.com'))->name('boom');
        $this->getJson('/api/v1/boom-test?token=secret', ['REMOTE_ADDR' => '203.0.113.9'])->assertStatus(500);
        Http::assertSent(function (Sent $r) {
            if ($r['log_name'] !== 'Nearly Home Exceptions') return false;
            $e = $r['entries'][0]; $json = json_encode($r->data());
            return $e['message'] === 'RuntimeException: Disk full for [email]' && $e['context']['exception'] === RuntimeException::class
                && $e['context']['route'] === 'GET api/v1/boom-test' && $e['context']['route_name'] === 'boom' && $e['section'] === 'Exception'
                && str_ends_with($e['source_file'], 'GameLogsTest.php') && !str_contains($json, '203.0.113.9') && !str_contains($json, 'secret');
        });
    }

    public function test_validation_errors_are_not_exceptions(): void
    {
        $this->configure();
        $this->postJson('/api/v1/logs', ['environment' => 'nope'])->assertUnprocessable();
        Http::assertNotSent(fn (Sent $r) => $r['log_name'] === 'Nearly Home Exceptions');
        $this->assertSame('error', ExceptionReport::entry(new RuntimeException('x'))['severity']);
    }

    public function test_health_goes_to_the_server_channel_and_pings_the_heartbeat(): void
    {
        $this->configure(['services.logalyzer.heartbeat_url' => 'https://heartbeat.test/api/heartbeat/nh/ping']);
        $this->artisan('monitor:health')->assertSuccessful();
        Http::assertSent(fn (Sent $r) => str_contains($r->url(), 'logalyzer.test') && $r['log_name'] === 'Nearly Home Server' && $r['log_type'] === 'system' && $r['source_type'] === 'sdk'
            && $r['entries'][0]['section'] === 'Health' && $r['entries'][0]['context']['checks']['database'] === 'ok'
            && in_array($r['entries'][0]['severity'], ['info', 'warning', 'error'], true));
        $this->assertSame('error', \App\Console\Commands\MonitorHealth::severity(['database' => 'error', 'storage' => 'ok'], []));
        $this->assertSame('warning', \App\Console\Commands\MonitorHealth::severity(['database' => 'ok'], ['disk_percent' => 88.0]));
        $this->assertSame('info', \App\Console\Commands\MonitorHealth::severity(['database' => 'ok'], ['disk_percent' => 40.0, 'memory_percent' => 50.0]));
        $this->assertSame('Failing: disk · disk 96.4%', \App\Console\Commands\MonitorHealth::summary(['database' => 'ok'], ['disk_percent' => 96.4]));
        Http::assertSent(fn (Sent $r) => $r->url() === 'https://heartbeat.test/api/heartbeat/nh/ping');
    }

    public function test_health_sends_only_changes_and_rare_repeats(): void
    {
        $this->configure(['services.logalyzer.heartbeat_url' => 'https://heartbeat.test/ping']);
        $health = fn () => Http::recorded()->filter(fn ($p) => str_contains($p[0]->url(), 'logalyzer.test'))->count();
        $pings = fn () => Http::recorded()->filter(fn ($p) => str_contains($p[0]->url(), 'heartbeat.test'))->count();
        for ($i = 0; $i < 5; $i++) $this->artisan('monitor:health')->assertSuccessful();
        $this->assertSame(1, $health(), 'Five healthy minutes send one entry');
        $this->assertSame(5, $pings(), 'The heartbeat is pinged every minute');
        $now = time();
        $this->assertTrue(\App\Console\Commands\MonitorHealth::due('warning', ['severity' => 'info', 'at' => $now], $now), 'A change is sent at once');
        $this->assertFalse(\App\Console\Commands\MonitorHealth::due('info', ['severity' => 'info', 'at' => $now - 3600], $now), 'Healthy repeats wait a day');
        $this->assertTrue(\App\Console\Commands\MonitorHealth::due('info', ['severity' => 'info', 'at' => $now - 86400], $now));
        $this->assertFalse(\App\Console\Commands\MonitorHealth::due('error', ['severity' => 'error', 'at' => $now - 600], $now), 'A lasting problem repeats every 15 minutes');
        $this->assertTrue(\App\Console\Commands\MonitorHealth::due('error', ['severity' => 'error', 'at' => $now - 900], $now));
    }

    public function test_a_slow_logalyzer_does_not_fail_the_scheduled_health_check(): void
    {
        config(['services.logalyzer.url' => 'https://logalyzer.test', 'services.logalyzer.token' => 'tok_test']);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'));
        $this->artisan('monitor:health')->assertSuccessful();
        $this->artisan('monitor:health')->assertSuccessful();
        Http::assertSentCount(0);
    }

    public function test_health_does_nothing_without_logalyzer(): void
    {
        Http::fake();
        $this->artisan('monitor:health')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_deploys_go_to_the_server_channel(): void
    {
        $this->configure();
        $this->artisan('monitor:deployed', ['--commit' => 'abc1234'])->assertSuccessful();
        $this->artisan('monitor:deployed', ['--failed' => 'database migration'])->assertSuccessful();
        Http::assertSent(fn (Sent $r) => $r['log_name'] === 'Nearly Home Server' && $r['entries'][0]['message'] === 'Deployed abc1234' && $r['entries'][0]['severity'] === 'notice' && $r['entries'][0]['section'] === 'Deploy');
        Http::assertSent(fn (Sent $r) => $r['entries'][0]['message'] === 'Deployment failed during: database migration' && $r['entries'][0]['severity'] === 'error');
    }

    public function test_channels_command_creates_all_four_standard_channels(): void
    {
        $this->configure();
        $this->artisan('logalyzer:channels')->assertSuccessful();
        $names = Http::recorded()->map(fn ($p) => $p[0]['log_name'])->sort()->values()->all();
        $this->assertSame(['Nearly Home', 'Nearly Home Exceptions', 'Nearly Home Frontend', 'Nearly Home Server'], $names);
        config(['services.logalyzer.url' => '']);
        $this->artisan('logalyzer:channels')->assertFailed();
    }

    public function test_health_is_scheduled_every_minute(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'monitor:health'));
        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
    }

    public function test_ceiling_rejections_and_rate_limits_are_tagged_for_the_app_channel(): void
    {
        $this->configure();
        $channel = Log::channel('logalyzer');
        $channel->warning('Scores above ceiling', ['player' => 1, 'rooms' => ['01.01'], 'section' => 'Leaderboard']);
        $channel->notice('Game logs rate-limited', ['route' => 'POST api/v1/logs', 'section' => 'Rate limit']);
        $channel->getLogger()->getHandlers()[0]->flush();
        Http::assertSent(function (Sent $r) {
            [$a, $b] = $r['entries'];
            return $r['log_name'] === 'Nearly Home' && $a['section'] === 'Leaderboard' && !isset($a['context']['section']) && $b['section'] === 'Rate limit';
        });
    }
}
