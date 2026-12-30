<?php

namespace App\Platform;

use App\Models\GeneralSetting;
use App\Models\StoreSetting;
use App\Models\Platform\Merchant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\PermissionRegistrar;

/**
 * The one place that points the app at a store: its database connection, cache,
 * session files and cookie, private files, site URL and name, and mail settings
 * (StoreSetting). Used by IdentifyMerchant for web requests and by merchants:run
 * for commands. activatePanel() points it at the platform itself, for the system admin
 * panel. forget() puts everything back to the .env store.
 */
class MerchantContext
{
    /** Config keys activate() changes, saved before the first change. */
    private const KEYS = [
        'database.default', 'cache.default', 'session.files', 'session.cookie',
        'filesystems.disks.private.root', 'app.url', 'app.name', 'sitemap.canonical_url',
        'mail.default', 'mail.mailers.smtp', 'mail.from',
    ];

    private ?Merchant $current = null;

    private bool $panel = false;

    private ?array $original = null;

    public function activate(Merchant $merchant, ?Request $request = null): void
    {
        $this->remember();
        $switching = $this->current?->getKey() !== $merchant->getKey();
        $this->panel = false;
        $id = $merchant->getKey();

        DB::setDefaultConnection($this->connectionFor($merchant));

        // Cache: a store of its own, copied from the configured default store.
        $store = config('cache.stores.'.$this->original['cache.default'], ['driver' => 'array']);
        if (($store['driver'] ?? null) === 'file') {
            $store['path'] = storage_path("framework/cache/data/merchants/{$id}");
        } else {
            $store['prefix'] = "m{$id}_";
        }
        config(['cache.stores.merchant' => $store, 'cache.default' => 'merchant']);
        Cache::forgetDriver('merchant');

        // Sessions: own folder and cookie name, so a session id from one store means nothing in another.
        $sessionFiles = storage_path("framework/sessions/merchants/{$id}");
        File::ensureDirectoryExists($sessionFiles);
        config(['session.files' => $sessionFiles, 'session.cookie' => $this->original['session.cookie']."_m{$id}"]);
        if ($switching) {
            app('session')->forgetDrivers();
        }

        config(['filesystems.disks.private.root' => $merchant->storage_key
            ? storage_path("app/private/merchants/{$merchant->storage_key}")
            : storage_path('app/private')]);
        Storage::forgetDisk('private');

        // Links in the sitemap always use the store's main domain, not .env's SITEMAP_CANONICAL_URL.
        $primaryRoot = 'https://'.($merchant->primaryHost() ?? $merchant->slug);
        config(['sitemap.canonical_url' => $primaryRoot]);
        if ($request) {
            config(['app.url' => $request->getSchemeAndHttpHost()]);
            URL::forceRootUrl(null);
        } else {
            config(['app.url' => $primaryRoot]);
            URL::forceRootUrl($primaryRoot);
        }

        if ($switching) {
            // Logged-in users and loaded permissions belong to the store they came from.
            Auth::forgetGuards();
        }
        $this->resetPermissions();

        $this->current = $merchant;
        config(['app.name' => rescue(fn () => GeneralSetting::current()?->name, null, false) ?: $merchant->name]);
        $this->refreshMail();
    }

    /**
     * The system admin panel: no store at all. The default connection is the platform database,
     * so a page that forgets to name a store finds no store tables instead of a wrong store.
     */
    public function activatePanel(Request $request): void
    {
        $this->remember();
        if ($this->panel) {
            return;
        }

        DB::setDefaultConnection('platform');

        $store = config('cache.stores.'.$this->original['cache.default'], ['driver' => 'array']);
        if (($store['driver'] ?? null) === 'file') {
            $store['path'] = storage_path('framework/cache/data/platform');
        } else {
            $store['prefix'] = 'platform_';
        }
        config(['cache.stores.merchant' => $store, 'cache.default' => 'merchant']);
        Cache::forgetDriver('merchant');

        $sessionFiles = storage_path('framework/sessions/platform');
        File::ensureDirectoryExists($sessionFiles);
        config(['session.files' => $sessionFiles, 'session.cookie' => 'platform_session']);
        app('session')->forgetDrivers();

        config(['app.url' => $request->getSchemeAndHttpHost(), 'app.name' => 'System admin']);
        URL::forceRootUrl(null);
        Auth::forgetGuards();
        $this->current = null;
        $this->panel = true;
    }

    public function isPanel(): bool
    {
        return $this->panel;
    }

    public function current(): ?Merchant
    {
        return $this->current;
    }

    /** Back to the .env store and configuration. */
    public function forget(): void
    {
        if ($this->original === null) {
            return;
        }

        DB::setDefaultConnection($this->original['database.default']);
        config($this->original);
        Cache::forgetDriver('merchant');
        app('session')->forgetDrivers();
        Storage::forgetDisk('private');
        URL::forceRootUrl(null);
        Auth::forgetGuards();
        $this->current = null;
        $this->panel = false;
        $this->original = null;
        $this->resetPermissions();
        $this->refreshMail();
    }

    /** Where this store's sitemap lives: outside the web root, one file per store. */
    public function sitemapPath(): string
    {
        return storage_path('app/sitemaps/'.($this->current ? $this->current->getKey() : 'default').'.xml');
    }

    /** Registers (or refreshes) the "store_<id>" connection for a merchant and returns its name. */
    public function connectionFor(Merchant $merchant): string
    {
        return $this->registerConnection('store_'.$merchant->getKey(), $merchant);
    }

    /**
     * A copy of the "mysql" connection aimed at the merchant's database. Server and
     * login come from the merchant row, else from config('platform.store_db').
     * An open connection is kept when its settings have not changed.
     */
    public function registerConnection(string $name, Merchant $merchant): string
    {
        $defaults = config('platform.store_db');
        $ownLogin = filled($merchant->db_username);

        $settings = array_merge(config('database.connections.mysql'), [
            'url' => null,
            'host' => $merchant->db_host ?: $defaults['host'],
            'port' => $merchant->db_port ?: $defaults['port'],
            'database' => $merchant->db_database,
            'username' => $ownLogin ? $merchant->db_username : $defaults['username'],
            'password' => $ownLogin ? (string) $merchant->db_password : $defaults['password'],
        ]);
        if (config("database.connections.{$name}") !== $settings) {
            config(["database.connections.{$name}" => $settings]);
            DB::purge($name);
        }

        return $name;
    }

    private function remember(): void
    {
        $this->original ??= collect(self::KEYS)->mapWithKeys(fn ($key) => [$key => config($key)])->all();
    }

    /** Mail already in use keeps the old store's server unless its config and mailers are rebuilt. */
    private function refreshMail(): void
    {
        if (app()->resolved('mail.manager')) {
            StoreSetting::applyMailConfig();
            app('mail.manager')->forgetMailers();
        }
    }

    private function resetPermissions(): void
    {
        if (app()->resolved(PermissionRegistrar::class)) {
            $registrar = app(PermissionRegistrar::class);
            $registrar->initializeCache();
            $registrar->clearPermissionsCollection();
        }
    }
}
