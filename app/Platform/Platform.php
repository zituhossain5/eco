<?php

namespace App\Platform;

class Platform
{
    /**
     * A per-store credential read from .env (config) is only a fallback while the
     * site runs as one store. With the platform on it would hand Eco Earth BD's
     * credentials to every store, so it is dropped.
     */
    public static function envFallback(mixed $value): mixed
    {
        return config('platform.enabled') ? null : $value;
    }

    /** Eco Earth BD, the store from before the platform (no storage_key), or the site running as one store. */
    public static function isOriginalStore(): bool
    {
        return ! config('platform.enabled') || app(MerchantContext::class)->current()?->storage_key === null;
    }

    /** The Google and Facebook login apps in .env belong to the original store. */
    public static function hasSocialLogin(): bool
    {
        return self::isOriginalStore();
    }

    /** The address of the system admin panel, or null while there is none. */
    public static function panelHost(): ?string
    {
        return config('platform.enabled') && filled(config('platform.domain')) ? 'admin.'.config('platform.domain') : null;
    }

    /** A link to another host of the platform. Only a local copy works without https. */
    public static function url(string $host, string $path): string
    {
        return (app()->isProduction() || request()->secure() ? 'https://' : 'http://').$host.$path;
    }
}
