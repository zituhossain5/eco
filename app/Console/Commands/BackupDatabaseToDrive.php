<?php

namespace App\Console\Commands;

use App\Services\DriveBackupRunner;
use Illuminate\Console\Command;
use RuntimeException;

class BackupDatabaseToDrive extends Command
{
    protected $signature = 'backup:database-to-drive';
    protected $description = 'Create and verify a private backup of every database (the platform and all stores) in Google Drive';

    public function handle(DriveBackupRunner $runner): int
    {
        try {
            $result = $runner->run(report: fn (string $name, ?string $problem) => $problem === null ? $this->line("{$name}: saved") : $this->error("{$name}: FAILED. {$problem}"));
            $this->info($result['warning']
                ? 'Backup uploaded successfully, but '.$result['warning']
                : 'Backup completed and uploaded to Google Drive.');
            return self::SUCCESS;
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
