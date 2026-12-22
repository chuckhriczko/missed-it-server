<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class CopyBackupsOffsite extends Command
{
    /** Finished snapshots only: never a .partial file. */
    private const SNAPSHOTS = '/*/database.sqlite';

    protected $signature = 'garden:backup-offsite';

    protected $description = 'Copy finished backups to off-server storage, compare them, then prune expired copies there';

    public function handle(): int
    {
        $remote = (string) config('operations.offsite_remote');
        if ($remote === '') {
            $this->warn('BACKUP_RCLONE_REMOTE is not set; backups exist only on this server.');

            return self::SUCCESS;
        }
        try {
            $keepDays = (int) config('operations.offsite_keep_days');
            if ($keepDays < 1) {
                throw new RuntimeException('Off-server retention must be at least one day.');
            }
            $root = storage_path('app/private/deploy-backups');
            // Everything missing, not just the newest, so a failed night catches up.
            // Existing copies are never overwritten by a damaged local file.
            $this->rclone('copy', $root, $remote, '--ignore-existing');
            $this->rclone('check', $root, $remote, '--one-way');
            // Only reached when the copies match, so the newest backups are safe.
            $this->rclone('delete', $remote, '--min-age', $keepDays.'d');
            $this->info('Off-server copies are up to date: '.$remote);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            Log::error('Off-server backup copy failed.', ['exception' => $exception]);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function rclone(string ...$arguments): void
    {
        Process::timeout(300)->run(['rclone', ...$arguments, '--include', self::SNAPSHOTS])->throw();
    }
}
