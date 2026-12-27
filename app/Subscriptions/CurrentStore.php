<?php

namespace App\Subscriptions;

use App\Platform\MerchantContext;

/**
 * The state of the store this request or command works on. Read from the database once per
 * request, never kept longer: a store that expires or is suspended is locked on the next click.
 */
class CurrentStore
{
    private const REQUEST_KEY = 'store.status';

    public function __construct(private readonly MerchantContext $merchants)
    {
    }

    /** Null while the platform is off or no store is chosen: nothing is ever locked then. */
    public function status(): ?StoreStatus
    {
        $merchant = $this->merchants->current();
        if (! config('platform.enabled') || $merchant === null) {
            return null;
        }

        $loaded = request()->attributes->get(self::REQUEST_KEY);
        if (! $loaded instanceof StoreStatus || $loaded->merchant->getKey() !== $merchant->getKey()) {
            $loaded = StoreStatus::of($merchant);
            request()->attributes->set(self::REQUEST_KEY, $loaded);
        }

        return $loaded;
    }

    public function isLocked(): bool
    {
        return (bool) $this->status()?->isLocked();
    }

    public function isViewOnly(): bool
    {
        return (bool) $this->status()?->isViewOnly();
    }

    /** After a change in the same request. */
    public function refresh(): void
    {
        request()->attributes->remove(self::REQUEST_KEY);
        $this->merchants->current()?->refresh();
    }
}
