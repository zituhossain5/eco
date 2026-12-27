<?php

namespace App\Console\Commands\Platform;

use App\Models\Platform\Merchant;
use App\Platform\MerchantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Runs an artisan command once for each active store, on that store's database,
 * cache and settings:  php artisan merchants:run "courier:check-status --limit=50"
 *
 * One store failing does not stop the others; the exit code is 1 if any failed.
 * With the platform off, the command runs once on the .env store.
 */
class RunForMerchants extends Command
{
    protected $signature = 'merchants:run
        {cmd : The command to run, with its options, in quotes}
        {--merchant=* : Only these stores (slugs)}';

    protected $description = 'Run an artisan command for every active store (or the given ones)';

    public function handle(MerchantContext $context): int
    {
        $command = (string) $this->argument('cmd');

        if (! config('platform.enabled')) {
            return Artisan::call($command, [], $this->output) === 0 ? self::SUCCESS : self::FAILURE;
        }

        $merchants = Merchant::query()
            ->where('status', 'active')
            ->when($this->option('merchant'), fn ($query, $slugs) => $query->whereIn('slug', $slugs))
            ->orderBy('id')
            ->get();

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
