<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\Logalyzer;
use Illuminate\Http\Request;
// POST /api/v1/feedback: what a player chose to tell us from Settings or the results card, forwarded to Logalyzer's game
// channel. It is anonymous: no player token is read, and the caller's address and user agent are never forwarded.
// Unlike /logs this waits for Logalyzer's answer, so the game never says thanks for a comment that was lost.
class FeedbackController extends Controller
{
    public const KINDS = ['fun' => 'Fun', 'hard' => 'Too hard', 'broken' => "Something's broken"];
    public const MAX_COMMENT = 500;
    private const CONTEXT = ['version' => 20, 'platform' => 30, 'os_version' => 60, 'device' => 80, 'engine' => 30, 'screen' => 20, 'scene' => 60];

    public function store(Request $request)
    {
        $rules = [
            'environment' => ['required', 'in:production,development'],
            'kind' => ['required', 'in:'.implode(',', array_keys(self::KINDS))],
            'comment' => ['nullable', 'string', 'max:'.self::MAX_COMMENT],
            'room' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'difficulty' => ['nullable', 'in:cruise,standard,expert'],
            'rooms' => ['nullable', 'integer', 'between:0,999'],
            'context' => ['nullable', 'array'],
        ];
        foreach (self::CONTEXT as $key => $max) $rules["context.$key"] = ['nullable', 'string', "max:$max"];
        $data = $request->validate($rules);

        $comment = trim(Logalyzer::scrub($data['comment'] ?? ''));
        $context = array_intersect_key($data['context'] ?? [], self::CONTEXT)
            + ['kind' => $data['kind'], 'room' => $data['room'] ?? null, 'difficulty' => $data['difficulty'] ?? null, 'rooms' => isset($data['rooms']) ? (int) $data['rooms'] : null];
        $sent = Logalyzer::send(Logalyzer::channel('frontend'), $data['environment'], 'godot', [[
            'severity' => 'notice', 'section' => 'Feedback', 'message' => self::KINDS[$data['kind']].($comment === '' ? '' : ': '.$comment),
            'occurred_at' => now()->toIso8601String(), 'context' => array_filter($context, fn ($v) => $v !== null && $v !== ''),
        ]], timeout: 5);
        return $sent ? response()->json(['accepted' => true], 202) : response()->json(['message' => 'Feedback could not be passed on. Try again later.'], 503);
    }
}
