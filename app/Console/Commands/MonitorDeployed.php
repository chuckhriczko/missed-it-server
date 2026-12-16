<?php

namespace App\Console\Commands;

use App\Services\Logalyzer;
use Illuminate\Console\Command;

// deploy/deploy.sh calls this at the end of a deployment, or when one fails, so the "Server" channel shows each deploy.
class MonitorDeployed extends Command
{
    protected $signature = 'monitor:deployed {--commit= : the deployed commit} {--failed= : the stage that failed}';

    protected $description = 'Record a deployment (or a failed one) in Logalyzer';

    public function handle(): int
    {
        $commit = mb_substr((string) $this->option('commit'), 0, 40);
        $failed = mb_substr((string) $this->option('failed'), 0, 100);
        $entry = ['severity' => $failed !== '' ? 'error' : 'notice', 'section' => 'Deploy', 'occurred_at' => now()->toIso8601String(),
            'message' => $failed !== '' ? "Deployment failed during: $failed" : 'Deployed'.($commit !== '' ? " $commit" : ''),
            'context' => array_filter(['commit' => $commit, 'failed_stage' => $failed, 'php' => PHP_VERSION])];
        if (! Logalyzer::send(Logalyzer::channel('server'), config('services.logalyzer.environment'), 'system', [$entry], 'sdk', 5.0)) {
            $this->warn('Logalyzer is not configured or did not accept the entry.');
        }

        return self::SUCCESS;
    }
}
