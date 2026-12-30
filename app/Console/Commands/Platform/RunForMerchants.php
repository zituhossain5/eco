<?php

namespace App\Console\Commands\Platform;

use App\Models\Platform\Merchant;
use App\Platform\MerchantContext;
use App\Subscriptions\StoreStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Runs an artisan command once for each store, on that store's database,
 * cache and settings:  php artisan merchants:run "courier:check-status --limit=50"
 *
 * Expired and suspended stores are included: they still need database updates, and their
 * parcels are still on the way. --open leaves them out, for jobs that serve an open shop.
 *
 * One store failing does not stop the others; the exit code is 1 if any failed.
 * With the platform off, the command runs once on the .env store.
 */
class RunForMerchants extends Command
{
    protected $signature = 'merchants:run
        {cmd : The command to run, with its options, in quotes}
        {--merchant=* : Only these stores (slugs)}
        {--open : Leave out stores that are locked now (expired, suspended, not started)}';

    protected $description = 'Run an artisan command for every store (or the given ones)';

    public function handle(MerchantContext $context): int
    {
        $command = (string) $this->argument('cmd');

        if (! config('platform.enabled')) {
            return Artisan::call($command, [], $this->output) === 0 ? self::SUCCESS : self::FAILURE;
        }

        $merchants = Merchant::query()
            ->when($this->option('merchant'), fn ($query, $slugs) => $query->whereIn('slug', $slugs))
            ->orderBy('id')
            ->get()
            ->when($this->option('open'), fn ($all) => $all->reject(fn ($merchant) => StoreStatus::of($merchant)->isLocked()));

        $failed = false;
        foreach ($merchants as $merchant) {
            try {
                $context->activate($merchant);
                $code = Artisan::call($command, [], $this->output);
                if ($code === 0) {
                    $this->line("{$merchant->slug}: ok");
                } else {
                    $failed = true;
                    $this->error("{$merchant->slug}: failed (exit code {$code})");
                }
            } catch (Throwable $e) {
                $failed = true;
                report($e);
                $this->error("{$merchant->slug}: failed ({$e->getMessage()})");
            } finally {
                $context->forget();
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
