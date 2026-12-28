<?php
namespace App\Services;
use App\Models\Puzzle;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class PublishPuzzle
{
    // Each document can be 100 KB and every nightly backup copies them all.
    public const LIMIT = 50;
    public function __construct(private PuzzleDocument $parser) {}
    public function publish(User $user, string $raw, string $difficulty, ?string $notes): Puzzle
    {
        try { $board = $this->parser->parse($raw); }
        catch (ValidationException $e) {
            Log::notice('Puzzle refused', ['creator' => $user->name, 'reason' => collect($e->errors())->flatten()->first()]);
            throw $e;
        }
        // One at a time for each creator, so uploads sent together can't each see the last free place.
        try { return Cache::lock('publish-puzzle:'.$user->id, 10)->block(5, fn () => $this->store($user, $raw, $board, $difficulty, $notes)); }
        catch (LockTimeoutException) { throw ValidationException::withMessages(['puzzle_json' => 'Another of your puzzles is still being saved. Try again in a moment.']); }
    }
    private function store(User $user, string $raw, array $board, string $difficulty, ?string $notes): Puzzle
    {
        if (Puzzle::where('user_id', $user->id)->count() >= self::LIMIT && !Puzzle::where('user_id', $user->id)->where('checksum', hash('sha256', $raw))->exists()) {
            throw ValidationException::withMessages(['puzzle_json' => 'You have shared '.self::LIMIT.' puzzles, the most one creator can. Remove one first.']);
        }
        // The unique index plus firstOrCreate also handles simultaneous retries.
        $puzzle = Puzzle::firstOrCreate([
            'user_id' => $user->id, 'checksum' => hash('sha256', $raw),
        ], [
            'slug' => (string) Str::uuid(), 'title' => $board['Title'], 'brief' => $board['Brief'],
            'notes' => $notes, 'difficulty' => $difficulty, 'document' => $raw,
            'mechanics' => $this->parser->mechanics($board), 'has_replay' => isset($board['Clear']),
        ]);
        if ($puzzle->wasRecentlyCreated) Log::info('Puzzle shared', ['id' => $puzzle->slug, 'title' => $puzzle->title, 'creator' => $user->name, 'difficulty' => $difficulty, 'has_replay' => $puzzle->has_replay]);
        return $puzzle;
    }
}
