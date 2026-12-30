<?php

namespace Tests\Feature\Platform;

use App\Models\BackupLog;
use App\Services\GoogleDriveBackupService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** The nightly Google Drive backup holds the platform and every store, each in a file of its own. */
class AllDatabasesBackupTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesPanel, UsesTwoStores;

    /** @var array<string, string> uploaded file name => name of the database inside */
    private array $uploaded = [];

    /** @var array<int, array> the file name starts that were cleaned up */
    private array $pruned = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->storeA->update(['storage_key' => null]); // the store from before the platform, like Eco Earth BD
        config(['backups.drive.enabled' => true, 'backups.encryption.enabled' => false, 'backups.retention_days' => 14]);
    }

    protected function tearDown(): void
    {
        foreach (glob(storage_path('app/private/backups/tmp/*-db-*')) ?: [] as $file) {
            if (preg_match('~-(platform|store-('.$this->storeA->id.'|'.$this->storeB->id.')-[a-z0-9-]+)-db-~', basename($file))) {
                @unlink($file);
            }
        }
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_the_platform_and_every_store_are_saved_in_their_own_file(): void
    {
        $this->storeB->update(['status' => 'suspended', 'suspended_at' => now()]);
        $this->drive();

        $this->artisan('backup:database-to-drive')->assertSuccessful()
            ->expectsOutputToContain('Platform: saved')->expectsOutputToContain('Store A: saved')->expectsOutputToContain('Store B: saved');

        $this->assertSame([
            'platform-db' => config('database.connections.platform.database'),
            "store-{$this->storeA->id}-store-a-db" => $this->storeA->db_database,
            "store-{$this->storeB->id}-store-b-db" => $this->storeB->db_database,
        ], $this->uploaded);
        $this->assertSame([
            ['platform-db'], ["store-{$this->storeA->id}-store-a-db", 'bilaighor-db'], ["store-{$this->storeB->id}-store-b-db"],
        ], $this->pruned, 'each database cleans up only its own old files');
        $this->assertSame(3, BackupLog::on('mysql')->where('status', 'success')->where('destination', 'google_drive')->count());
    }

    public function test_one_failing_database_does_not_stop_the_others_and_keeps_its_old_backups(): void
    {
        $this->storeA->update(['db_database' => 'no_such_database_testing']);
        $this->drive();

        $this->artisan('backup:database-to-drive')->assertFailed()
            ->expectsOutputToContain('Store A: FAILED')->expectsOutputToContain('Store B: saved');

        $this->assertSame(['platform-db', "store-{$this->storeB->id}-store-b-db"], array_keys($this->uploaded));
        $this->assertNotContains('bilaighor-db', array_merge(...$this->pruned));
        $this->assertSame(1, BackupLog::on('mysql')->where('status', 'failed')->where('filename', 'like', "store-{$this->storeA->id}-%")->count());
    }

    public function test_a_long_store_name_still_fits(): void
    {
        $this->storeB->update(['slug' => str_repeat('b', 63)]);
        config(['backups.encryption.enabled' => true, 'backups.encryption.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->drive();

        $this->artisan('backup:database-to-drive')->assertSuccessful();

        $this->assertLessThanOrEqual(100, BackupLog::on('mysql')->max(DB::raw('CHAR_LENGTH(filename)')));
    }

    public function test_the_panel_shows_a_system_admin_which_backup_is_late(): void
    {
        $log = fn (string $file, string $status, int $hoursAgo) => (new BackupLog)->setConnection('mysql')->forceFill([
            'type' => 'database', 'destination' => 'google_drive', 'filename' => $file.'-2026-01-01-02-00-00.sql.gz', 'status' => $status,
            'completed_at' => now()->subHours($hoursAgo), 'error_message' => $status === 'failed' ? 'Database dump failed.' : null,
        ])->save();
        $log('platform-db', 'success', 5);
        $log('bilaighor-db', 'success', 6); // from before the move: still the backup of store A
        $log("store-{$this->storeB->id}-store-b-db", 'success', 80);
        $log("store-{$this->storeB->id}-store-b-db", 'failed', 3);

        $page = $this->onPanel($this->systemUser())->get($this->panel(''))->assertOk()->assertSee('Backups')->getContent();
        $rows = array_map(fn ($row) => trim(preg_replace('/\s+/', ' ', strip_tags($row))), explode('<tr data-backup', $page));
        $this->assertStringContainsString('Saved', $rows[1]);
        $this->assertStringContainsString('Store A', $rows[2]);
        $this->assertStringContainsString('Saved', $rows[2]);
        $this->assertStringContainsString('Store B', $rows[3]);
        $this->assertStringContainsString('Late', $rows[3]);
        $this->assertStringContainsString('Database dump failed.', $rows[3]);

        $this->onPanel($this->systemUser('staff', ['platform.merchants.view']))->get($this->panel(''))->assertOk()->assertDontSee('data-backup', false);
    }

    public function test_the_panel_opens_when_the_backup_log_cannot_be_read(): void
    {
        config(['database.connections.mysql.database' => 'no_such_database_testing']);
        DB::purge('mysql');

        $this->onPanel($this->systemUser())->get($this->panel(''))->assertOk()->assertDontSee('data-backup', false);
    }

    public function test_the_panel_says_so_when_automatic_backup_is_off(): void
    {
        config(['backups.drive.enabled' => false]);

        $this->onPanel($this->systemUser())->get($this->panel(''))->assertOk()->assertSee('Automatic backup is off');
    }

    public function test_only_a_visiting_system_admin_opens_the_drive_page_and_only_in_the_old_store(): void
    {
        foreach (['a', 'b'] as $store) {
            $this->onStore($store, function () {
                User::where('status', 1)->update(['status' => 0]);
                $this->owner();
            });
        }
        $owner = $this->onStore('a', fn () => User::where('status', 1)->first());
        $this->actingAsAt('a', $owner)->get('http://a.saas.test/admin/backups')->assertForbidden();

        $this->visit($this->systemUser('staff', ['platform.merchants.view', 'platform.support.login']), $this->storeA);
        $this->get('http://a.saas.test/admin/backups')->assertForbidden();

        $this->visit($this->systemUser(), $this->storeB);
        $this->get('http://b.saas.test/admin/backups')->assertForbidden();

        $this->visit($this->systemUser(), $this->storeA);
        $this->get('http://a.saas.test/admin/backups')->assertOk()->assertSee('Connect Google Drive');
        $this->post('http://a.saas.test/admin/backups/database')->assertForbidden();
        $this->get('http://a.saas.test/admin/error-log')->assertForbidden();
    }

    /** In a store as its owner, through the panel. */
    private function visit($by, $store): void
    {
        $this->flushSession();
        $link = $this->onPanel($by)->post($this->panel("stores/{$store->id}/support"), ['reason' => 'Backups'])->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($link)->assertRedirect();
    }

    /** Google Drive, imitated: remembers what was uploaded and cleaned up. */
    private function drive(): void
    {
        $drive = Mockery::mock(GoogleDriveBackupService::class);
        $drive->shouldReceive('configured')->andReturn(true);
        $drive->shouldReceive('checkAccess');
        $drive->shouldReceive('uploadAndVerify')->andReturnUsing(function (string $path, string $filename, int $size) {
            if (! preg_match('~^(.+-db)-\d{4}-\d{2}-\d{2}-\d{2}-\d{2}-\d{2}\.sql\.gz(\.enc)?$~', $filename, $name)) {
                throw new RuntimeException('unexpected name '.$filename);
            }
            $start = isset($name[2]) ? '' : (string) gzread(gzopen($path, 'rb'), 4000);
            $this->uploaded[$name[1]] = preg_match('~Database: (\S+)~', $start, $inside) ? $inside[1] : '';

            return ['id' => 'file-'.count($this->uploaded), 'size' => $size, 'created_at' => now()->toIso8601String()];
        });
        $drive->shouldReceive('pruneOldBackups')->andReturnUsing(function (int $days, ?string $keep, array $names) {
            $this->pruned[] = $names;

            return 0;
        });
        $this->app->instance(GoogleDriveBackupService::class, $drive);
    }
}
