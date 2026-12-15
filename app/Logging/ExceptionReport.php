<?php
namespace App\Logging;
use App\Services\Logalyzer;
use Illuminate\Http\Request;
use Throwable;
// The "Exceptions" channel: each reported exception, with the route and player that hit it, sent after the response.
// It's in addition to the log stack's entry. No address, user agent, query string or request body is included.
// Laravel doesn't report validation, authentication, 404 or other 4xx HTTP exceptions, so they never reach here.
class ExceptionReport
{
    public static function entry(Throwable $e, ?Request $request = null): array
    {
        $context = ['exception' => $e::class, 'trace' => mb_substr($e->getTraceAsString(), 0, 4000)];
        if ($previous = $e->getPrevious()) $context['caused_by'] = $previous::class.': '.Logalyzer::scrub(mb_substr($previous->getMessage(), 0, 300));
        if ($request) {
            $context['route'] = $request->method().' '.$request->path();
            if ($name = $request->route()?->getName()) $context['route_name'] = $name;
            try { if ($player = $request->user('sanctum')?->id) $context['player_id'] = $player; } catch (Throwable) {}
        } elseif (app()->runningInConsole()) {
            $context['command'] = implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 3));
        }
        return [
            'severity' => 'error', 'message' => Logalyzer::scrub(mb_substr($e::class.': '.$e->getMessage(), 0, 1000)), 'section' => 'Exception',
            'occurred_at' => now()->toIso8601String(),
            'source_file' => mb_substr(str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile()), 0, 500), 'line_number' => max(1, $e->getLine()),
            'context' => $context,
        ];
    }

    public static function report(Throwable $e): void
    {
        if (!Logalyzer::configured()) return;
        try {
            // Artisan commands have a request object too, but never a route.
            $request = app()->bound('request') && request()->route() ? request() : null;
            $entry = self::entry($e, $request);
            app()->terminating(fn () => Logalyzer::send(Logalyzer::channel('exceptions'), config('services.logalyzer.environment'), 'laravel', [$entry]));
        } catch (Throwable) {
            // Reporting must never cause more errors.
        }
    }
}
