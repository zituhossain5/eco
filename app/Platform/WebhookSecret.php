<?php

namespace App\Platform;

/**
 * Courier webhook secrets (RedX URL token, Pathao signature) derived from APP_KEY.
 *
 * APP_KEY is shared by every store, so each store's secret also includes its merchant id;
 * otherwise one store's admin could post courier updates to another store's orders.
 * A store moved in from before the platform (no storage key, e.g. Eco Earth BD) and a site
 * with the platform off keep the value already registered with the courier.
 */
class WebhookSecret
{
    public static function for(string $name): string
    {
        $merchant = config('platform.enabled') ? app(MerchantContext::class)->current() : null;
        $message = $merchant !== null && $merchant->storage_key !== null
            ? $name.'|merchant:'.$merchant->id
            : $name;

        return substr(hash_hmac('sha256', $message, (string) config('app.key')), 0, 40);
    }
}
