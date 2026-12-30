<?php

namespace Tests\Concerns;

use App\Models\Platform\PlatformUser;
use App\Platform\MerchantContext;
use App\Support\Totp;
use Illuminate\Http\Request;

/** The system admin panel in tests: http://admin.saas.test. Use with UsesPlatformDatabase or UsesTwoStores. */
trait UsesPanel
{
    protected const PANEL = 'http://admin.saas.test';

    protected function setUpPanel(): void
    {
        $this->setUpPlatformDatabase();
        config(['platform.enabled' => true, 'platform.domain' => 'saas.test']);
    }

    protected function tearDownPanel(): void
    {
        $this->app->make(MerchantContext::class)->forget();
        $this->emptyPlatformTables();
    }

    /** A system account that has set up two-factor. */
    protected function systemUser(string $role = 'admin', array $permissions = [], array $attributes = []): PlatformUser
    {
        $user = new PlatformUser;
        $user->forceFill($attributes + [
            'name' => 'System '.$role, 'email' => uniqid().'@system.test', 'password' => 'system-secret',
            'role' => $role, 'permissions' => $permissions, 'is_active' => true,
            'two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    /** Logged in to the panel, second step included. */
    protected function onPanel(PlatformUser $user): static
    {
        // Switching to the panel forgets who is logged in, so it comes first.
        $this->app->make(MerchantContext::class)->activatePanel(Request::create(self::PANEL));

        $this->actingAs($user, 'platform')->withSession(['panel.stamp' => $user->loginStamp()]);
        // actingAs also makes "platform" the default guard, which hides that a page (@can) forgot to
        // do so. A browser starts with the default from config/auth.php.
        $this->app['auth']->shouldUse('admin');

        return $this;
    }

    protected function panel(string $path): string
    {
        return self::PANEL.'/system'.($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
