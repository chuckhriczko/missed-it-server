<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Score;
use App\Services\DailyRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
// Nearly Home's global leaderboards (config/leaderboard.php).
// POST /api/v1/scores keeps each player's best per room and difficulty; scores above a room's ceiling are refused.
// GET /api/v1/leaderboards/{board} ranks players on the whole campaign ("overall"), a chapter ("cinder") or a room ("cinder-01").
// The "ranked" field combines Standard and Expert; Cruise, with its route preview, has its own board.
class LeaderboardController extends Controller
{
    public const FIELDS = ['ranked' => ['standard', 'expert'], 'cruise' => ['cruise']];

    public function submit(Request $request)
    {
        $rooms = config('leaderboard.rooms');
        $data = $request->validate([
            'game_version' => ['nullable', 'string', 'max:20'],
            'scores' => ['required', 'array', 'min:1', 'max:100'],
            // A campaign room, or the room of the day ("daily-YYYY-MM-DD", or that with "-standard"; difficulty "standard" for both) while that day is open.
            'scores.*.room' => ['required', 'string', fn ($a, $v, $fail) => is_string($v) && (isset($rooms[$v]) || DailyRoom::open($v)) ? null : $fail('That room has no leaderboard.')],
            'scores.*.difficulty' => ['required', 'string', Rule::in(config('leaderboard.difficulties'))],
            'scores.*.score' => ['required', 'integer', 'min:0'],
            'scores.*.stars' => ['required', 'integer', 'min:0', 'max:3'],
        ]);
        $user = $request->user();
        $accepted = 0;
        $rejected = [];
        foreach ($data['scores'] as $entry) {
            $daily = DailyRoom::room($entry['room']);
            $ceiling = $daily ? ($rooms[$daily] ?? 0) : $rooms[$entry['room']];
            if ($entry['score'] > $ceiling || ($daily && $entry['difficulty'] !== 'standard')) { $rejected[] = $entry['room']; continue; }
            DB::transaction(function () use ($user, $entry, $data) {
                $best = Score::firstOrNew(['user_id' => $user->id, 'room' => $entry['room'], 'difficulty' => $entry['difficulty']]);
                if ($best->exists && $best->score >= $entry['score'] && $best->stars >= $entry['stars']) return;
                $best->fill([
                    'score' => max($best->score ?? 0, $entry['score']),
                    'stars' => max($best->stars ?? 0, $entry['stars']),
                    'game_version' => $data['game_version'] ?? null,
                ])->save();
            });
            $accepted++;
        }
        if ($rejected) \Illuminate\Support\Facades\Log::warning('Scores above ceiling', ['player' => $user->id, 'rooms' => $rejected, 'section' => 'Leaderboard']);
        return response()->json(['accepted' => $accepted, 'rejected' => $rejected])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $board)
    {
        $rooms = array_keys(config('leaderboard.rooms'));
        $chapters = config('leaderboard.chapters');
        abort_unless($board === 'overall' || in_array($board, $chapters, true) || in_array($board, $rooms, true) || DailyRoom::listed($board), 404);
        $field = $request->query('field', 'ranked');
        abort_unless(is_string($field) && isset(self::FIELDS[$field]), 404);
        $limit = min(100, max(1, (int) $request->query('limit', 50)));

        $totals = $this->totals($board, self::FIELDS[$field]);
        $top = (clone $totals)->orderByDesc('total')->orderBy('reached')->orderBy('users.id')->limit($limit)->get();
        // On a room's board tied players share a rank, because many reach the same best score. Elsewhere the first to get there leads.
        $shared = in_array($board, $rooms, true);
        $scores = $top->map(fn ($row) => (int) $row->total)->values();
        $entries = $top->values()->map(fn ($row, $i) => ['rank' => ($shared ? $scores->search((int) $row->total) : $i) + 1, 'name' => $row->name, 'score' => (int) $row->total, 'rooms' => (int) $row->rooms]);

        $me = null;
        if ($user = auth('sanctum')->user()) {
            $mine = (clone $totals)->where('users.id', $user->id)->first();
            if ($mine) {
                $above = fn ($score) => DB::query()->fromSub($totals, 't')->where('total', '>', $score);
                $ahead = $shared ? $above($mine->total)->count() : DB::query()->fromSub($totals, 't')
                    ->where(fn ($q) => $q->where('total', '>', $mine->total)->orWhere(fn ($q) => $q->where('total', $mine->total)->where('reached', '<', $mine->reached)))
                    ->count();
                $me = ['rank' => $ahead + 1, 'name' => $user->name, 'score' => (int) $mine->total, 'rooms' => (int) $mine->rooms, 'hidden' => (bool) $user->hidden_from_boards];
                // The next score to beat in this room, and its rank.
                if ($shared) {
                    $next = $above($mine->total)->min('total');
                    $me['next'] = $next === null ? null : ['rank' => $above($next)->count() + 1, 'score' => (int) $next];
                }
            }
        }
        $players = DB::query()->fromSub($totals, 't')->count();
        return response()->json(['board' => $board, 'field' => $field, 'players' => $players, 'data' => $entries, 'me' => $me])
            // With a player's own place in it, the reply is theirs alone.
            ->header('Cache-Control', $user ? 'private, max-age=30' : 'public, max-age=30');
    }

    // One row per visible player: the sum of their best score in each room on this board, and when they last improved it.
    private function totals(string $board, array $difficulties)
    {
        $best = Score::query()
            ->selectRaw('user_id, room, MAX(score) AS best, MAX(updated_at) AS reached')
            ->whereIn('difficulty', $difficulties)
            ->when($board !== 'overall', fn ($q) => str_contains($board, '-') ? $q->where('room', $board) : $q->where('room', 'like', $board.'-%'))
            // Rooms of the day have their own boards and stay out of the campaign total.
            ->when($board === 'overall', fn ($q) => $q->where('room', 'not like', 'daily-%'))
            ->groupBy('user_id', 'room');
        return DB::query()->fromSub($best, 'b')
            ->join('users', 'users.id', '=', 'b.user_id')
            ->where('users.hidden_from_boards', false)
            ->groupBy('users.id', 'users.name')
            ->selectRaw('users.id AS id, users.name AS name, SUM(b.best) AS total, COUNT(*) AS rooms, MAX(b.reached) AS reached');
    }
}
