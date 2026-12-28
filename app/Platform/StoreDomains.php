<?php

namespace App\Platform;

use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantDomain;
use App\Subscriptions\SubscriptionManager;
use Illuminate\Support\Facades\DB;

/** The addresses of a store: which ones are allowed, and one main domain at all times. */
class StoreDomains
{
    public function __construct(private readonly Activity $activity)
    {
    }

    /** Why no store can use this address, or null when it is free. */
    public static function problem(string $host): ?string
    {
        $platform = (string) config('platform.domain');
        $reserved = array_map(fn ($name) => "{$name}.{$platform}", config('platform.reserved_subdomains'));

        return match (true) {
            strlen($host) > 253 || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9][a-z0-9-]{0,61}[a-z0-9]$/', $host) => "\"{$host}\" is not a domain. Write it like shop.example.com, without https://.",
            $platform !== '' && $host === $platform => 'The platform domain itself cannot belong to a store.',
            $platform !== '' && in_array($host, $reserved, true) => 'That subdomain is reserved for the platform.',
            MerchantDomain::where('host', $host)->exists() => "The domain {$host} already belongs to a store.",
            default => null,
        };
    }

    public static function type(string $host): string
    {
        $platform = (string) config('platform.domain');

        return $platform !== '' && str_ends_with($host, '.'.$platform) ? 'subdomain' : 'custom';
    }

    public function add(Merchant $merchant, string $host): MerchantDomain
    {
        $host = MerchantDomain::normalizeHost($host);

        return $this->locked($merchant, function () use ($merchant, $host) {
            if ($problem = self::problem($host)) {
                throw new PlatformProblem($problem, 'host');
            }
            $domain = $merchant->domains()->create(['host' => $host, 'type' => self::type($host), 'is_primary' => $merchant->domains()->doesntExist()]);
            $this->activity->record('store.domain_added', $merchant, $host);

            return $domain;
        });
    }

    public function makeMain(Merchant $merchant, MerchantDomain $domain): void
    {
        $this->locked($merchant, function () use ($merchant, $domain) {
            $old = $merchant->primaryHost();
            $this->setMain($merchant, $domain);
            if ($old !== $domain->host) {
                $this->activity->record('store.domain_main', $merchant, $domain->host, ['main' => $old], ['main' => $domain->host]);
            }
        });
    }

    public function remove(Merchant $merchant, MerchantDomain $domain): void
    {
        $this->locked($merchant, function () use ($merchant, $domain) {
            if ($merchant->domains()->count() < 2) {
                throw new PlatformProblem('A store needs at least one domain. Add the new one first.', 'host');
            }
            $domain->delete();
            if ($domain->is_primary) {
                $this->setMain($merchant, $merchant->domains()->orderBy('id')->firstOrFail());
            }
            $this->activity->record('store.domain_removed', $merchant, $domain->host);
        });
    }

    private function setMain(Merchant $merchant, MerchantDomain $domain): void
    {
        $merchant->domains()->whereKeyNot($domain->getKey())->update(['is_primary' => false]);
        $domain->update(['is_primary' => true]);
    }

    private function locked(Merchant $merchant, \Closure $change): mixed
    {
        return DB::connection('platform')->transaction(function () use ($merchant, $change) {
            SubscriptionManager::lock($merchant->getKey());

            return $change();
        });
    }
}
