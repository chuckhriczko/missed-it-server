<?php

namespace Tests\Feature;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SqliteConcurrencyTest extends TestCase
{
    public function test_readers_continue_and_a_waiting_writer_succeeds_after_commit(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'garden-concurrency-');
        $config = config('database.connections.sqlite');
        $config['database'] = $path;
        $config['url'] = null;
        $writer = $reader = $process = null;
        $pipes = [];
        try {
            $writer = DB::build($config);
            $reader = DB::build($config);
            $writer->statement('CREATE TABLE evidence (id INTEGER PRIMARY KEY, value INTEGER)');
            $writer->statement('INSERT INTO evidence VALUES (1, 0)');
            $this->assertSame('wal', $writer->selectOne('PRAGMA journal_mode')->journal_mode);
            $this->assertSame(5000, $writer->selectOne('PRAGMA busy_timeout')->timeout);
            $writer->beginTransaction();
            $writer->update('UPDATE evidence SET value = 1 WHERE id = 1');
            $code = <<<'PHP'
require $argv[1];
$config = json_decode($argv[2], true);
$connection = (new Illuminate\Database\Connectors\SQLiteConnector)->connect($config);
echo "ready\n";
flush();
$connection->exec('UPDATE evidence SET value = value + 1 WHERE id = 1');
echo "done\n";
PHP;
            $process = proc_open([PHP_BINARY, '-r', $code, base_path('vendor/autoload.php'), json_encode($config)],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $this->assertIsResource($process);
            fclose($pipes[0]);
            stream_set_timeout($pipes[1], 10);
            $this->assertSame("ready\n", fgets($pipes[1]));
            usleep(100000);
            $this->assertTrue(proc_get_status($process)['running']);
            $this->assertSame(0, $reader->selectOne('SELECT value FROM evidence')->value);
            $writer->commit();
            $this->assertSame("done\n", fgets($pipes[1]), stream_get_contents($pipes[2]));
            $this->assertSame(0, proc_close($process));
            $process = null;
            $this->assertSame(2, $reader->selectOne('SELECT value FROM evidence')->value);
        } finally {
            if ($writer?->transactionLevel()) {
                $writer->rollBack();
            }
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $writer?->disconnect();
            $reader?->disconnect();
            foreach ([$path, $path.'-wal', $path.'-shm'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    // The rate limiter counts in the database cache: read the counter, then write it, in one transaction. Requests that
    // arrive together (2026-12-28: ten in a second, a third of them answered 500) must each be counted, not refused.
    public function test_parallel_rate_limit_counters_wait_for_each_other(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'garden-counters-');
        $config = ['database' => $path, 'url' => null] + config('database.connections.sqlite');
        $workers = 4;
        $each = 100;
        $processes = [];
        $db = null;
        try {
            $db = DB::build($config);
            $db->statement('CREATE TABLE cache (key varchar PRIMARY KEY, value text NOT NULL, expiration integer NOT NULL)');
            (new DatabaseStore($db, 'cache'))->put('hits', 0, 600);
            $code = <<<'PHP'
require $argv[1];
$connection = (new Illuminate\Database\Connectors\ConnectionFactory(new Illuminate\Container\Container))->make(json_decode($argv[2], true), 'counters');
$store = new Illuminate\Cache\DatabaseStore($connection, 'cache');
$failed = 0;
for ($i = 0; $i < (int) $argv[3]; $i++) {
    try { $store->increment('hits'); } catch (Illuminate\Database\QueryException) { $failed++; }
}
echo $failed;
PHP;
            foreach (range(1, $workers) as $n) {
                $process = proc_open([PHP_BINARY, '-r', $code, base_path('vendor/autoload.php'), json_encode($config), (string) $each],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                $this->assertIsResource($process);
                $processes[] = [$process, $pipes];
            }
            $failed = array_map(fn ($p) => stream_get_contents($p[1][1]).stream_get_contents($p[1][2]), $processes);
            $this->assertSame(array_fill(0, $workers, '0'), $failed);
            $this->assertSame($workers * $each, (int) (new DatabaseStore($db, 'cache'))->get('hits'));
        } finally {
            foreach ($processes as [$process, $pipes]) {
                array_map('fclose', $pipes);
                proc_terminate($process);
                proc_close($process);
            }
            $db?->disconnect();
            foreach ([$path, $path.'-wal', $path.'-shm'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
