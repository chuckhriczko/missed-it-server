<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class FeedbackTest extends TestCase
{
    use RefreshDatabase;
    private function configure(int $status = 202): void
    {
        config(['services.logalyzer.url' => 'https://logalyzer.test', 'services.logalyzer.token' => 'tok_test']);
        Http::fake(['logalyzer.test/*' => Http::response([], $status)]);
    }
    private function feedback(array $overrides = []): array
    {
        return array_replace(['environment' => 'production', 'kind' => 'hard', 'comment' => 'Moon is too fast, write me at kid@example.com', 'room' => 'ring-04', 'difficulty' => 'standard', 'rooms' => 12,
            'context' => ['version' => '0.282.0', 'device' => 'Pixel 7', 'ip' => '203.0.113.9']], $overrides);
    }
    public function test_feedback_reaches_logalyzer_without_personal_details(): void
    {
        $this->configure();
        $this->postJson('/api/v1/feedback', $this->feedback())->assertAccepted()->assertJson(['accepted' => true]);
        Http::assertSent(function (Sent $r) {
            $e = $r['entries'][0];
            return $r['log_name'] === 'Nearly Home Frontend' && $r['environment'] === 'production' && $e['section'] === 'Feedback' && $e['severity'] === 'notice'
                && $e['message'] === 'Too hard: Moon is too fast, write me at [email]'
                && $e['context'] == ['version' => '0.282.0', 'device' => 'Pixel 7', 'kind' => 'hard', 'room' => 'ring-04', 'difficulty' => 'standard', 'rooms' => 12];
        });
    }
    public function test_a_choice_alone_is_enough(): void
    {
        $this->configure();
        $this->postJson('/api/v1/feedback', ['environment' => 'production', 'kind' => 'fun'])->assertAccepted();
        Http::assertSent(fn (Sent $r) => $r['entries'][0]['message'] === 'Fun');
    }
    public function test_lost_feedback_is_not_called_accepted(): void
    {
        $this->configure(500);
        $this->postJson('/api/v1/feedback', $this->feedback())->assertStatus(503);
        config(['services.logalyzer.token' => null]);
        $this->postJson('/api/v1/feedback', $this->feedback())->assertStatus(503);
    }
    public function test_malformed_feedback_is_refused(): void
    {
        $this->configure();
        foreach ([['kind' => 'angry'], ['comment' => str_repeat('x', 501)], ['room' => '<b>'], ['difficulty' => 'easy']] as $bad)
            $this->postJson('/api/v1/feedback', $this->feedback($bad))->assertUnprocessable();
        Http::assertNothingSent();
    }
    public function test_feedback_is_rate_limited(): void
    {
        $this->configure();
        for ($i = 0; $i < 5; $i++) $this->postJson('/api/v1/feedback', $this->feedback())->assertAccepted();
        $this->postJson('/api/v1/feedback', $this->feedback())->assertTooManyRequests();
    }
}
