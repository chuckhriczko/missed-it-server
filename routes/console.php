<?php
use App\Models\Puzzle;
use App\Models\User;
use App\Services\PuzzleDocument;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schedule;

Schedule::command('garden:backup')->dailyAt('02:15')->timezone('UTC')->withoutOverlapping(120);
// Copies nothing until BACKUP_RCLONE_REMOTE is set.
Schedule::command('garden:backup-offsite')->dailyAt('02:30')->timezone('UTC')->withoutOverlapping(30);
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('02:45')->timezone('UTC')->withoutOverlapping();
// Logalyzer's "Server" channel and heartbeat. It does nothing until LOGALYZER_URL and LOGALYZER_TOKEN are set.
Schedule::command('monitor:health')->everyMinute()->withoutOverlapping(5);

// Logalyzer creates a log group on its first entry: this sends one notice to each standard channel so all four exist.
Artisan::command('logalyzer:channels', function () {
    if (! \App\Services\Logalyzer::configured()) { $this->error('Set LOGALYZER_URL and LOGALYZER_TOKEN first.'); return 1; }
    $types = ['app' => 'laravel', 'exceptions' => 'laravel', 'server' => 'system', 'frontend' => 'godot'];
    $failed = 0;
    foreach (config('services.logalyzer.channels') as $key => $name) {
        $ok = \App\Services\Logalyzer::send($name, config('services.logalyzer.environment'), $types[$key] ?? 'laravel',
            [['severity' => 'notice', 'message' => 'Channel ready', 'section' => 'Setup', 'occurred_at' => now()->toIso8601String(), 'context' => ['channel' => $key]]]);
        $this->line(($ok ? 'ok      ' : 'FAILED  ').$name);
        $failed += $ok ? 0 : 1;
    }
    return $failed ? 1 : 0;
})->purpose('Create the four standard Logalyzer channels by sending one notice to each');

Artisan::command('garden:examples', function (PuzzleDocument $parser) {
    $author = User::firstOrCreate(['email'=>'studio-examples@missed-it.invalid'], ['name'=>'Studio examples','password'=>Str::random(64)]);
    foreach (glob(resource_path('examples/*.json')) as $file) {
        $raw=file_get_contents($file);
        $d=$parser->parse($raw);
        Puzzle::firstOrCreate(['user_id'=>$author->id,'checksum'=>hash('sha256',$raw)], [
            'slug'=>(string) Str::uuid(), 'title'=>$d['Title'], 'brief'=>$d['Brief'],
            'notes'=>'A starting template adapted from the game’s WorkshopExamples.cs. Try it in Puzzle Studio and make it your own. No clear replay is included.',
            'difficulty'=>$d['Title']==='Spring bank' ? 'gentle' : 'tricky',
            'document'=>$raw,'mechanics'=>$parser->mechanics($d),'has_replay'=>false,
        ]);
    }
    $this->info('Studio example templates are available. Existing examples were preserved.');
})->purpose('Add three optional Puzzle Studio example templates');

// Leaderboard moderation: keep a player's name off (or put it back on) Nearly Home's global boards. Their scores are kept.
Artisan::command('board:hide {player : user id or exact name} {--show : put the player back on the boards}', function () {
    $key = $this->argument('player');
    $users = ctype_digit($key) ? User::whereKey((int) $key)->get() : User::where('name', $key)->get();
    if ($users->isEmpty()) { $this->error("No player matches “{$key}”."); return 1; }
    foreach ($users as $user) {
        $user->forceFill(['hidden_from_boards' => ! $this->option('show')])->save();
        $this->info(($this->option('show') ? 'Showing ' : 'Hiding ')."#{$user->id} {$user->name}");
    }
    return 0;
})->purpose('Hide a player from the leaderboards, or show them again with --show');

// Play stats are kept for a year (the privacy page says so), then deleted.
Schedule::call(fn () => \App\Models\PlayStat::where('created_at', '<', now()->subDays(\App\Models\PlayStat::KEEP_DAYS))->delete())->name('play-stats:prune')->dailyAt('03:05')->timezone('UTC');
Schedule::call(fn () => \App\Models\PlayStep::where('created_at', '<', now()->subDays(\App\Models\PlayStep::KEEP_DAYS))->delete())->name('play-steps:prune')->dailyAt('03:06')->timezone('UTC');
