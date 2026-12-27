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
}
