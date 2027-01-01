<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// One anonymous "how far did this install get" note from Nearly Home ("Step" notes on POST /api/v1/logs). The game sends
// each step once per install, so counts are close to player counts. No player, device or address is stored.
class PlayStep extends Model
{
    public const UPDATED_AT = null;
    public const KEEP_DAYS = 365;
    // In the order a player meets them. The same names as the game's SpaceSteps.All.
    public const STEPS = [
        'started' => 'Started a new game', 'first_launch' => 'Launched a pod', 'first_clear' => 'Cleared a room',
        'vesta_done' => 'Finished Vesta', 'saturn_done' => 'Finished Saturn', 'titan_preview' => 'Cleared the free Titan room',
        'unlock_shown' => 'Saw the unlock screen', 'unlock_tapped' => 'Tapped Unlock', 'unlock_bought' => 'Bought the full game',
        'finished' => 'Finished the game', 'daily_docked' => 'Docked a room of the day', 'shared' => 'Opened the share sheet',
        'review_asked' => 'Was asked for a review', 'feedback_asked' => 'Was asked for feedback',
    ];
    protected $fillable = ['step', 'difficulty', 'rooms', 'stars', 'game_version', 'environment'];
    protected function casts(): array { return ['rooms' => 'integer', 'stars' => 'integer']; }

    // Anything malformed is skipped rather than refused, like PlayStat.
    public static function fromEntry(array $context, ?string $version, string $environment): ?self
    {
        $step = $context['step'] ?? null; $difficulty = $context['difficulty'] ?? null;
        if (!is_string($step) || !isset(self::STEPS[$step])) return null;
        return self::create([
            'step' => $step, 'difficulty' => in_array($difficulty, ['cruise', 'standard', 'expert'], true) ? $difficulty : null,
            'rooms' => max(0, min(999, (int) ($context['rooms'] ?? 0))), 'stars' => max(0, min(999, (int) ($context['stars'] ?? 0))),
            'game_version' => is_string($version) ? substr($version, 0, 20) : null, 'environment' => $environment,
        ]);
    }
}
