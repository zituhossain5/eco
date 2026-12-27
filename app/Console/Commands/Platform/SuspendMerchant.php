<?php

namespace App\Console\Commands\Platform;

use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use Illuminate\Console\Command;

/**
 * Locks a store by hand, or opens it again. The dates of its subscription do not change.
 *
 *   merchant:suspend shop --reason="Fake products"
 *   merchant:suspend shop --lift
 */
class SuspendMerchant extends Command
{
    use ReadsSubscriptionOptions;

    protected $signature = 'merchant:suspend
        {slug : Store short name}
        {--reason= : Why; only the system admin sees it}
        {--lift : End the suspension}';

    protected $description = 'Suspend a store, or end its suspension';

    public function handle(SubscriptionManager $subscriptions): int
    {
        return $this->guarded(function () use ($subscriptions) {
            $merchant = $this->store($this->argument('slug'));
            $this->option('lift') ? $subscriptions->reactivate($merchant) : $subscriptions->suspend($merchant, (string) $this->option('reason'));
            $this->info($this->describe(StoreStatus::of($merchant)));
        });
    }
}
