<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
use Throwable;
// Sends structured entries to Logalyzer (POST /api/ingest/entries). The token stays on this server:
// the game reports through /api/v1/reports and /api/v1/logs instead of holding a Logalyzer token, which can read and delete logs.
// Sending never throws, so logging can't break a request.
class Logalyzer
{
    public static function configured(): bool { return filled(config('services.logalyzer.url')) && filled(config('services.logalyzer.token')); }
    // The log group for one of the standard channels in config/services.php: app, exceptions, server or frontend.
    public static function channel(string $key): string { return (string) config("services.logalyzer.channels.$key"); }
    // $timeout overrides the configured one; web requests keep the short default, scheduled commands can wait longer.
    public static function send(string $logName, string $environment, string $logType, array $entries, string $sourceType = 'sdk', ?float $timeout = null): bool
    {
        if (!self::configured() || $entries === []) return false;
        $timeout ??= config('services.logalyzer.timeout');
        try {
            $body = ['log_name' => $logName, 'environment' => $environment, 'log_type' => $logType, 'source_type' => $sourceType, 'entries' => array_values($entries)];
            if (filled(config('services.logalyzer.project_id'))) $body['project_id'] = (int) config('services.logalyzer.project_id');
            return Http::withToken(config('services.logalyzer.token'))->acceptJson()
                ->timeout($timeout)->connectTimeout($timeout)
                ->withOptions(['allow_redirects' => false])
                ->post(rtrim(config('services.logalyzer.url'), '/').'/api/ingest/entries', $body)->successful();
        } catch (Throwable) {
            return false;
        }
    }

    // Keys that may carry personal or secret data are dropped from client context, whatever their value.
    private const SENSITIVE = ['token', 'password', 'passwd', 'secret', 'auth', 'authorization', 'bearer', 'cookie', 'session', 'email', 'mail',
        'phone', 'ip', 'address', 'addr', 'imei', 'serial', 'uuid', 'guid', 'udid', 'advertising', 'adid', 'idfa', 'gaid', 'lat', 'lng', 'lon', 'location', 'apikey', 'purchase'];
    // Identifiers of the device, install or account; the server adds the player's own id itself.
    private const IDS = ['device', 'install', 'installation', 'android', 'user', 'account', 'player', 'ad', 'vendor', 'hardware'];
    public static function sensitiveKey(string $key): bool
    {
        $parts = preg_split('/[^a-z0-9]+/', strtolower($key)) ?: [];
        return array_intersect($parts, self::SENSITIVE) !== [] || (end($parts) === 'id' && array_intersect($parts, self::IDS) !== []);
    }
    // Masks things that look like an email address, a bearer or Sanctum token, a long secret, or an IP address.
    public static function scrub(string $text): string
    {
        return preg_replace([
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
            '/\bBearer\s+\S+/i',
            '/\b\d+\|[A-Za-z0-9]{20,}\b/',
            '/\b[A-Za-z0-9_\-]{32,}\b/',
            '/\b(?:\d{1,3}\.){3}\d{1,3}\b/',
            '/\b(?:[0-9a-f]{1,4}:){4,7}[0-9a-f]{1,4}\b/i',
        ], ['[email]', 'Bearer [token]', '[token]', '[secret]', '[ip]', '[ip]'], $text) ?? '';
    }
}
