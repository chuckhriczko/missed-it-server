<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// One anonymous play note from Nearly Home: a room cleared or left, with its launches, misses, hints and time. From 0.275.0
// also "away" (the game was switched away from mid-room) and "back" (it returned). An away without a back is a player who
// closed the game there. The notes can't be paired up, so only a room's totals say how many quit.
class PlayStat extends Model
{
    public const UPDATED_AT = null;
    public const KEEP_DAYS = 365;
    public const OUTCOMES = ['cleared', 'left', 'away', 'back'];
    protected $fillable = ['room', 'outcome', 'difficulty', 'launches', 'misses', 'retries', 'hints', 'kit', 'seconds', 'stars', 'score', 'game_version', 'environment'];
    protected function casts(): array { return ['kit' => 'boolean', 'launches' => 'integer', 'misses' => 'integer', 'retries' => 'integer', 'hints' => 'integer', 'seconds' => 'integer', 'stars' => 'integer', 'score' => 'integer']; }

    // A "Play" entry's context, as SpaceLab.StatSend writes it. Anything malformed is skipped rather than refused,
    // because the same entry is still forwarded to Logalyzer.
    public static function fromEntry(array $context, ?string $version, string $environment): ?self
    {
        $room = $context['room'] ?? null; $outcome = $context['outcome'] ?? null; $difficulty = $context['difficulty'] ?? null;
        if (!is_string($room) || !preg_match('/^[a-z]+-(\d{2}|plate|gate|challenge|\d{4}-\d{2}-\d{2}(-standard)?)$/', $room) || !in_array($outcome, self::OUTCOMES, true)
            || !in_array($difficulty, ['cruise', 'standard', 'expert'], true)) return null;
        $count = fn (string $key, int $max) => max(0, min($max, (int) ($context[$key] ?? 0)));
        return self::create([
            'room' => $room, 'outcome' => $outcome, 'difficulty' => $difficulty,
            'launches' => $count('launches', 9999), 'misses' => $count('misses', 9999), 'retries' => $count('retries', 9999),
            'hints' => $count('hints', 99), 'kit' => (bool) ($context['kit'] ?? false), 'seconds' => $count('seconds', 86400),
            'stars' => $outcome === 'cleared' && isset($context['stars']) ? $count('stars', 3) : null,
            'score' => $outcome === 'cleared' && isset($context['score']) ? $count('score', 10_000_000) : null,
            'game_version' => is_string($version) ? substr($version, 0, 20) : null, 'environment' => $environment,
        ]);
    }
}
