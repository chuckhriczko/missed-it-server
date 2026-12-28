<?php
namespace App\Console\Commands;
use App\Models\PlayStat;
use Illuminate\Console\Command;
// Which Nearly Home rooms are too hard? Per room: visits (a clear, a leave, or closing the game there), how many ended in a clear, launches and
// misses per clear, how often Hint was used, and minutes per clear. The hardest rooms are listed first.
class StatsRooms extends Command
{
    protected $signature = 'stats:rooms {--days=30 : only notes from the last N days} {--difficulty= : cruise, standard or expert}
        {--build= : only this game version} {--dev : include development builds} {--json : print JSON instead of a table}';
    protected $description = 'Report anonymous play stats per campaign room, hardest first';

    public function handle(): int
    {
        // Older away and back notes are read too: one half of a pair may be from before the cutoff.
        $since = now()->subDays((int) $this->option('days'));
        $query = PlayStat::query()->where(fn ($q) => $q->where('created_at', '>=', $since)->orWhereIn('outcome', ['away', 'back']))->orderBy('id');
        if (!$this->option('dev')) $query->where('environment', 'production');
        if ($d = $this->option('difficulty')) $query->where('difficulty', $d);
        if ($v = $this->option('build')) $query->where('game_version', $v);
        $rows = self::report($query->get(), $since);
        if ($this->option('json')) { $this->line(json_encode($rows, JSON_PRETTY_PRINT)); return self::SUCCESS; }
        if (!$rows) { $this->info('No play stats match.'); return self::SUCCESS; }
        $this->table(['room', 'visits', 'clears', 'quits', 'clear %', 'launches/clear', 'misses/clear', 'hint %', 'min/clear', 'stars'],
            array_map(fn ($r) => [$r['room'], $r['visits'], $r['clears'], $r['quits'], $r['clear_rate'], $r['launches_per_clear'], $r['misses_per_clear'], $r['hint_rate'], $r['minutes_per_clear'], $r['stars']], $rows));
        return self::SUCCESS;
    }

    // A clear note carries the whole room's tally, retries included, so launches per clear is the total over clears.
    // Visits that ended in a leave or a quit count against the clear rate. Away and back notes only count
    // quits, because their tallies are unfinished. Rooms sort by clear rate, then launches.
    public static function report($stats, $since = null): array
    {
        $rows = [];
        foreach ($stats->groupBy('room') as $room => $all) {
            $quits = self::quits($all, $since);
            $notes = $all->whereIn('outcome', ['cleared', 'left']);
            $visits = $notes->count() + $quits;
            if (!$visits) continue;
            $clears = $notes->where('outcome', 'cleared');
            $n = max(1, $clears->count());
            $rows[] = [
                'room' => $room, 'visits' => $visits, 'clears' => $clears->count(), 'quits' => $quits,
                'clear_rate' => (int) round(100 * $clears->count() / $visits),
                'launches_per_clear' => round($notes->sum('launches') / $n, 1),
                'misses_per_clear' => round($notes->sum('misses') / $n, 1),
                'hint_rate' => (int) round(100 * $notes->where('hints', '>', 0)->count() / max(1, $notes->count())),
                'minutes_per_clear' => round($notes->sum('seconds') / 60 / $n, 1),
                'stars' => $clears->count() ? round($clears->avg('stars'), 1) : null,
            ];
        }
        usort($rows, fn ($a, $b) => [$a['clear_rate'], -$a['launches_per_clear']] <=> [$b['clear_rate'], -$b['launches_per_clear']]);
        return $rows;
    }

    // One room's "away" notes that no "back" followed. A back repeats its away's tally (time away isn't counted, and
    // seconds may round either way), so that pairs them, also when the back arrived first. An estimate: an offline phone
    // sends nothing, a send that lost its answer repeats, and two players could have the same tally.
    private static function quits($notes, $since): int
    {
        $tally = fn ($n) => [$n->difficulty, $n->launches, $n->misses, $n->hints, $n->game_version];
        $pair = fn ($away, $back) => $tally($away) === $tally($back) && abs($back->seconds - $away->seconds) <= 1;
        $open = $early = [];
        foreach ($notes as $n) {
            if ($n->outcome === 'back') {
                foreach (array_reverse($open, true) as $i => $away) if ($pair($away, $n)) { unset($open[$i]); continue 2; }
                $early[] = $n;
            } elseif ($n->outcome === 'away') {
                foreach ($early as $i => $back) if ($pair($n, $back)) { unset($early[$i]); continue 2; }
                $open[] = $n;
            }
        }
        return count(array_filter($open, fn ($n) => !$since || $n->created_at >= $since));
    }
}
