<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class OffsiteBackupTest extends TestCase
{
    private array $commands = [];

    private function fakeRclone(?string $failing = null): void
    {
        config(['operations.offsite_remote' => 'remote:bucket/missed-it', 'operations.offsite_keep_days' => 90]);
        Process::fake(function ($process) use ($failing) {
            $this->commands[] = $process->command;

            return Process::result(exitCode: $process->command[1] === $failing ? 1 : 0);
        });
    }

    public function test_backups_are_copied_and_compared_before_old_copies_are_removed(): void
    {
        $this->fakeRclone();
        $this->artisan('garden:backup-offsite')->assertSuccessful();

        $root = storage_path('app/private/deploy-backups');
        $only = ['--include', '/*/database.sqlite'];
        $this->assertSame([
            ['rclone', 'copy', $root, 'remote:bucket/missed-it', '--ignore-existing', ...$only],
            ['rclone', 'check', $root, 'remote:bucket/missed-it', '--one-way', ...$only],
            ['rclone', 'delete', 'remote:bucket/missed-it', '--min-age', '90d', ...$only],
        ], $this->commands);
    }

    public function test_a_failed_copy_or_comparison_is_logged_and_removes_nothing(): void
    {
        foreach (['copy', 'check'] as $failing) {
            $this->commands = [];
            $this->fakeRclone($failing);
            Log::shouldReceive('error')->once()->withArgs(fn ($message) => $message === 'Off-server backup copy failed.');
            $this->artisan('garden:backup-offsite')->assertFailed();
            $this->assertNotContains('delete', array_column($this->commands, 1));
        }
    }

    public function test_nothing_is_copied_until_a_destination_is_set(): void
    {
        $this->fakeRclone();
        config(['operations.offsite_remote' => null]);
        $this->artisan('garden:backup-offsite')->expectsOutputToContain('only on this server')->assertSuccessful();
        $this->assertSame([], $this->commands);
    }

    public function test_the_copy_runs_after_the_nightly_backup(): void
    {
        $times = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'garden:backup'))
            ->mapWithKeys(fn ($event) => [trim(strrchr($event->command, ' ')) => $event->expression]);
        $this->assertSame('15 2 * * *', $times['garden:backup']);
        // chuck's own cron line: the site's account has no access to the off-server storage.
        $this->assertArrayNotHasKey('garden:backup-offsite', $times);
        $this->assertMatchesRegularExpression('/^30 2 \* \* \* chuck .*garden:backup-offsite/m', file_get_contents(base_path('deploy/missed-it.cron')));
    }
}
