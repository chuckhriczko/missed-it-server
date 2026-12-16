<?php

namespace App\Console\Commands;

use App\Services\Logalyzer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

// The "Server" channel's health entry, scheduled every minute like Chain Reaction's monitor:health.
// It checks the database, storage and disk, adds load and memory where the host shows them, and then pings
// the Logalyzer heartbeat monitor (LOGALYZER_HEARTBEAT_URL) if the database answered.
class MonitorHealth extends Command
{
    protected $signature = 'monitor:health';

    protected $description = 'Send the server health summary to Logalyzer and ping its heartbeat';

    public function handle(): int
    {
        if (! Logalyzer::configured()) {
            $this->warn('LOGALYZER_URL / LOGALYZER_TOKEN are not set; nothing sent.');

            return self::SUCCESS;
        }
        $checks = self::checks();
        $metrics = self::metrics();
        $severity = self::severity($checks, $metrics);
        $entry = ['severity' => $severity, 'message' => self::summary($checks, $metrics), 'section' => 'Health',
            'occurred_at' => now()->toIso8601String(), 'context' => ['checks' => $checks, 'host' => $metrics]];
        // The check runs every minute, but an entry goes out only when the status changes, while a warning or error
        // lasts (every REPEAT_PROBLEM seconds), or once a day while healthy. The heartbeat ping is what shows it's alive.
        $last = self::lastSent();
        if (self::due($severity, $last, time())) {
            if (Logalyzer::send(Logalyzer::channel('server'), config('services.logalyzer.environment'), 'system', [$entry], 'sdk', 5.0)) {
                self::remember($severity);
            } else {
                // Not a health failure: exiting non-zero would make the scheduler log an error (and send that too).
                $this->warn('Logalyzer did not accept the health entry; it will be tried again next minute.');
            }
        }
        if ($checks['database'] === 'ok' && filled($heartbeat = config('services.logalyzer.heartbeat_url'))) {
            try {
                Http::timeout(5)->withOptions(['allow_redirects' => false])->get($heartbeat);
            } catch (Throwable) {
                // A missed ping is what the heartbeat monitor is for.
            }
        }
        if ($this->getOutput()->isVerbose()) {
            $this->line($entry['message']);
        }

        return self::SUCCESS;
    }

    public const REPEAT_HEALTHY = 86400, REPEAT_PROBLEM = 900;
    private const LAST = 'monitor-health:last';

    public static function due(string $severity, ?array $last, int $now): bool
    {
        if (! $last || ($last['severity'] ?? null) !== $severity) {
            return true;
        }

        return $now - (int) ($last['at'] ?? 0) >= ($severity === 'info' ? self::REPEAT_HEALTHY : self::REPEAT_PROBLEM);
    }

    // Production's cache is the database; the file cache keeps this working when the database is what's down.
    private static function store(): ?string
    {
        return config('cache.default') === 'database' ? 'file' : null;
    }

    private static function lastSent(): ?array
    {
        try {
            $last = Cache::store(self::store())->get(self::LAST);

            return is_array($last) ? $last : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function remember(string $severity): void
    {
        try {
            Cache::store(self::store())->forever(self::LAST, ['severity' => $severity, 'at' => time()]);
        } catch (Throwable) {
            // Worst case the next run sends again.
        }
    }

    public static function checks(): array
    {
        try {
            DB::select('select 1');
            $database = 'ok';
        } catch (Throwable) {
            $database = 'error';
        }

        return ['database' => $database, 'storage' => is_writable(storage_path('framework')) ? 'ok' : 'error'];
    }

    public static function metrics(): array
    {
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        $metrics = ['disk_percent' => $free !== false && $total ? round((1 - $free / $total) * 100, 1) : null,
            'disk_free_gb' => $free !== false ? round($free / 1073741824, 1) : null];
        if (function_exists('sys_getloadavg') && ($load = @sys_getloadavg())) {
            $metrics['load_1m'] = round($load[0], 2);
        }
        $meminfo = is_readable('/proc/meminfo') ? (string) @file_get_contents('/proc/meminfo') : '';
        if (preg_match('/^MemTotal:\s+(\d+)/m', $meminfo, $t) && preg_match('/^MemAvailable:\s+(\d+)/m', $meminfo, $a) && (int) $t[1] > 0) {
            $metrics['memory_percent'] = round((1 - (int) $a[1] / (int) $t[1]) * 100, 1);
        }

        return $metrics;
    }

    public static function severity(array $checks, array $metrics): string
    {
        if (in_array('error', $checks, true) || ($metrics['disk_percent'] ?? 0) >= 95) {
            return 'error';
        }

        return ($metrics['disk_percent'] ?? 0) >= 85 || ($metrics['memory_percent'] ?? 0) >= 90 ? 'warning' : 'info';
    }

    public static function summary(array $checks, array $metrics): string
    {
        $failed = array_keys(array_filter($checks, fn ($s) => $s !== 'ok'));
        if (($metrics['disk_percent'] ?? 0) >= 95) {
            $failed[] = 'disk';
        }
        $parts = [$failed ? 'Failing: '.implode(', ', $failed) : 'Healthy'];
        foreach (['disk_percent' => 'disk', 'memory_percent' => 'memory'] as $key => $label) {
            if (isset($metrics[$key])) {
                $parts[] = "$label {$metrics[$key]}%";
            }
        }
        if (isset($metrics['load_1m'])) {
            $parts[] = "load {$metrics['load_1m']}";
        }

        return implode(' · ', $parts);
    }
}
