<?php
namespace App\Console\Commands;
use App\Models\PlayStep;
use Illuminate\Console\Command;
// Where do Nearly Home players stop? How many installs reached each step, in the order players meet them.
class StatsSteps extends Command
{
    protected $signature = 'stats:steps {--days=30 : only notes from the last N days} {--build= : only this game version} {--dev : include development builds} {--json : print JSON instead of a table}';
    protected $description = 'Report how many installs reached each step of the game';

    public function handle(): int
    {
        $query = PlayStep::query()->where('created_at', '>=', now()->subDays((int) $this->option('days')));
        if (!$this->option('dev')) $query->where('environment', 'production');
        if ($v = $this->option('build')) $query->where('game_version', $v);
        $counts = $query->selectRaw('step, count(*) as n')->groupBy('step')->pluck('n', 'step');
        $rows = array_map(fn ($step, $label) => ['step' => $step, 'what' => $label, 'installs' => (int) ($counts[$step] ?? 0)], array_keys(PlayStep::STEPS), PlayStep::STEPS);
        if ($this->option('json')) { $this->line(json_encode($rows, JSON_PRETTY_PRINT)); return self::SUCCESS; }
        if (!$counts->sum()) { $this->info('No steps match.'); return self::SUCCESS; }
        $this->table(['step', 'what', 'installs'], $rows);
        return self::SUCCESS;
    }
}
