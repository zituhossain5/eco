<?php

namespace App\Services;

use App\Models\BackupLog;
use App\Platform\BackupTarget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class DriveBackupRunner
{
    /**
     * Saves every database (BackupTarget::all). One that fails does not stop the others; the
     * exception at the end names it.
     *
     * @param  ?callable(string $name, ?string $problem): void  $report  called after each database
     * @return array{log: BackupLog, warning: ?string}
     */
    public function run(?int $adminId = null, ?callable $report = null): array
    {
        if (! config('backups.drive.enabled')) {
            throw new RuntimeException('Automatic Google Drive backups are disabled');
        }

        $targets = BackupTarget::all();
        $lock = Cache::lock('admin-database-backup-generation', 1800 * count($targets));
        if (! $lock->get()) {
            throw new RuntimeException('A database backup is already running');
        }

        $results = $failed = [];
        try {
            foreach ($targets as $target) {
                try {
                    $results[] = $this->save($target, $adminId);
                    $report && $report($target->name, null);
                } catch (RuntimeException $e) {
                    $failed[$target->name] = $e;
                    $report && $report($target->name, $e->getMessage());
                }
            }
        } finally {
            $lock->release();
        }

        if ($failed !== []) {
            throw count($targets) === 1 ? reset($failed) : new RuntimeException('Backup failed for: '.implode(', ', array_keys($failed)).'. The others were saved.');
        }

        return ['log' => end($results)['log'], 'warning' => implode(' ', array_unique(array_filter(array_column($results, 'warning')))) ?: null];
    }

    /** @return array{log: BackupLog, warning: ?string} */
    private function save(BackupTarget $target, ?int $adminId): array
    {
        $log = null;
        $compressed = null;
        $upload = null;
        $stage = 'dump';
        try {
            $log = BackupLog::create([
                'type' => 'database',
                'destination' => 'google_drive',
                'filename' => $target->fileName(),
                'status' => 'running',
                'started_at' => now(),
                'created_by' => $adminId,
            ]);
            Log::info('Drive database backup started', ['backup_log_id' => $log->id]);

            if (config('backups.encryption.enabled')) {
                $stage = 'encryption';
                app(BackupEncryptionService::class)->assertConfigured();
                $stage = 'dump';
            }

            $stage = 'configuration';
            $drive = app(GoogleDriveBackupService::class);
            if (! $drive->configured()) {
                throw new RuntimeException('Drive backup configuration is incomplete');
            }
            $drive->checkAccess();
            $stage = 'dump';

            $compressed = app(DatabaseBackupService::class)->generate(true, $target);
            $log->update(['filename' => $compressed['filename']]);
            Log::info('Drive database dump and compression complete', ['backup_log_id' => $log->id]);

            $upload = $compressed;
            if (config('backups.encryption.enabled')) {
                $stage = 'encryption';
                $upload = app(BackupEncryptionService::class)->encrypt($compressed);
                if (! @unlink($compressed['path'])) {
                    throw new RuntimeException('Unencrypted temporary backup could not be removed');
                }
                Log::info('Drive database backup encrypted', ['backup_log_id' => $log->id]);
            }

            $stage = 'upload';
            $remote = $drive->uploadAndVerify(
                $upload['path'], $upload['filename'], $upload['size']
            );
            $log->update([
                'filename' => $upload['filename'],
                'size_bytes' => $remote['size'],
                'drive_file_id' => $remote['id'],
                'encrypted' => (bool) config('backups.encryption.enabled'),
                'status' => 'success',
                'completed_at' => now(),
            ]);
            Log::info('Drive database backup uploaded and verified', ['backup_log_id' => $log->id]);

            $warnings = [];
            if (! @unlink($upload['path'])) {
                $warnings[] = 'Local temporary backup could not be removed.';
                Log::warning('Drive backup local cleanup failed', ['backup_log_id' => $log->id]);
            }

            try {
                $drive->pruneOldBackups(
                    (int) config('backups.retention_days'), $remote['id'], $target->fileNames
                );
                Log::info('Drive database backup retention complete', ['backup_log_id' => $log->id]);
            } catch (Throwable $e) {
                $warnings[] = 'Retention cleanup failed.';
                Log::warning('Drive backup retention failed', [
                    'backup_log_id' => $log->id, 'exception' => get_class($e),
                ]);
            }

            if ($warnings !== []) $log->update(['warning_message' => implode(' ', $warnings)]);

            return ['log' => $log->fresh(), 'warning' => $warnings !== [] ? implode(' ', $warnings) : null];
        } catch (Throwable $e) {
            $safeDriveMessages = [
                'Connect Google Drive before creating an off-server backup.',
                'Google Drive authorization expired. Reconnect Google Drive from Backup Management.',
                'Google Drive token refresh failed.',
                'Google Drive access token was rejected. Retry the connection test.',
                'Backup folder is unavailable to this app. Clear the configured folder ID or disconnect and reconnect to create a new folder.',
                'Configured Google Drive ID is not an active folder.',
                'Google Drive cannot add files to the backup folder.',
                'Google Drive lacks write permission for the backup folder.',
                'Google Drive API is not enabled for this project.',
                'Google Drive storage quota or item limit exceeded.',
                'Google Drive denied access to the backup folder.',
            ];
            $safe = match (true) {
                in_array($e->getMessage(), $safeDriveMessages, true) => $e->getMessage(),
                $stage === 'configuration' => 'Google Drive backup is not configured or accessible.',
                $stage === 'dump' => 'Database dump failed.',
                $stage === 'encryption' => 'Backup encryption failed.',
                default => 'Google Drive upload or verification failed.',
            };
            Log::error('Drive database backup failed', [
                'backup_log_id' => $log?->id, 'stage' => $stage,
                'exception' => get_class($e), 'category' => $safe,
            ]);
            if ($log !== null) {
                $log->update([
                    'status' => 'failed',
                    'filename' => $upload['filename'] ?? $compressed['filename'] ?? $log->filename,
                    'size_bytes' => $upload['size'] ?? $compressed['size'] ?? null,
                    'encrypted' => $upload !== null && str_ends_with($upload['filename'], '.enc'),
                    'error_message' => $safe,
                    'completed_at' => now(),
                ]);
            }
            // Preserve the private compressed/encrypted file for a short retry window.
            throw new RuntimeException($safe, previous: $e);
        }
    }
}
