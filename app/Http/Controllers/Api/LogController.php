<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\PlayStat;
use App\Models\PlayStep;
use App\Services\Logalyzer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;
use function Illuminate\Support\defer;
// POST /api/v1/logs: the game's own log entries (notable events and problems), forwarded to Logalyzer's game channel.
// Like Chain Reaction's /client-log, a player token is optional: with one, the entry carries the player's id; without, it's anonymous.
// Only listed context is kept, keys that could hold personal data are dropped, and emails, tokens and addresses in text are masked.
// The caller's address, user agent and request body are never forwarded.
class LogController extends Controller
{
    private const CLIENT = ['version' => 20, 'platform' => 30, 'os_version' => 60, 'device' => 80, 'engine' => 30, 'screen' => 20, 'scene' => 60];
    private const LEVELS = ['info', 'notice', 'warning', 'error', 'critical'];
    public const MAX_ENTRIES = 20, MAX_MESSAGE = 1000, MAX_KEYS = 12, MAX_VALUE = 200, MAX_CONTEXT_BYTES = 2048;

    public function store(Request $request)
    {
        $rules = [
            'channel' => ['nullable', 'string', 'in:'.implode(',', config('services.logalyzer.client_channels'))],
            'environment' => ['required', 'in:production,development'],
            'context' => ['nullable', 'array'],
            'entries' => ['required', 'array', 'min:1', 'max:'.self::MAX_ENTRIES],
            'entries.*.severity' => ['required', 'in:'.implode(',', self::LEVELS)],
            'entries.*.message' => ['required', 'string', 'max:'.self::MAX_MESSAGE],
            'entries.*.section' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._-]*$/'],
            'entries.*.occurred_at' => ['nullable', 'date'],
            'entries.*.context' => ['nullable', 'array', 'max:'.self::MAX_KEYS],
        ];
        foreach (self::CLIENT as $key => $max) $rules["context.$key"] = ['nullable', 'string', "max:$max"];
        $data = validator($request->all(), $rules)->after(fn (Validator $v) => $this->checkContext($v, $request))->validate();

        $client = array_filter(array_intersect_key($data['context'] ?? [], self::CLIENT), fn ($v) => $v !== null && $v !== '');
        $player = $request->user('sanctum')?->id;
        $entries = array_map(function (array $e) use ($client, $player) {
            $context = [];
            foreach ($e['context'] ?? [] as $key => $value) {
                if (Logalyzer::sensitiveKey((string) $key)) continue;
                $context[$key] = is_string($value) ? Logalyzer::scrub($value) : $value;
            }
            return [
                'severity' => $e['severity'], 'message' => Logalyzer::scrub($e['message']), 'section' => $e['section'] ?? 'Game',
                'occurred_at' => $this->when($e['occurred_at'] ?? null),
                'context' => $client + $context + array_filter(['player_id' => $player]),
            ];
        }, $data['entries']);

        // Play notes are also kept here for `stats:rooms`. They are anonymous: the game sends them without a token.
        foreach ($data['entries'] as $e) if (($e['section'] ?? null) === 'Play') PlayStat::fromEntry($e['context'] ?? [], $client['version'] ?? null, $data['environment']);

        // Progress steps are kept for `stats:steps`, just as anonymously.
        foreach ($data['entries'] as $e) if (($e['section'] ?? null) === 'Step') PlayStep::fromEntry($e['context'] ?? [], $client['version'] ?? null, $data['environment']);

        $forward = Logalyzer::configured();
        $channel = Logalyzer::channel($data['channel'] ?? 'frontend');
        if ($forward) defer(fn () => Logalyzer::send($channel, $data['environment'], 'godot', $entries));
        return response()->json(['accepted' => count($entries), 'forwarded' => $forward], 202);
    }

    // Entry context: lowercase keys, and only short scalar values, at most MAX_CONTEXT_BYTES in all.
    private function checkContext(Validator $v, Request $request): void
    {
        foreach ((array) $request->input('entries', []) as $i => $entry) {
            $context = is_array($entry) ? ($entry['context'] ?? null) : null;
            if (!is_array($context)) continue;
            foreach ($context as $key => $value) {
                if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) $v->errors()->add("entries.$i.context", 'Context keys are lowercase words of up to 40 characters.');
                elseif (!(is_null($value) || is_bool($value) || is_int($value) || is_float($value) || (is_string($value) && mb_strlen($value) <= self::MAX_VALUE)))
                    $v->errors()->add("entries.$i.context.$key", 'Context values are numbers, true/false or text of up to '.self::MAX_VALUE.' characters.');
            }
            if (strlen((string) json_encode($context)) > self::MAX_CONTEXT_BYTES) $v->errors()->add("entries.$i.context", 'An entry\'s context is limited to '.self::MAX_CONTEXT_BYTES.' bytes.');
        }
    }

    // The device clock can be wrong: times in the future or more than a week old are replaced with the time received.
    private function when(?string $at): string
    {
        $time = $at ? Carbon::parse($at) : null;
        return ($time && $time->lte(now()->addMinutes(5)) && $time->gte(now()->subDays(7)) ? $time : now())->toIso8601String();
    }
}
