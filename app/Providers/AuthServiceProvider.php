<?php

namespace App\Providers;

use App\Access\AccessControl;
use App\Access\PermissionCatalog;
use App\Auth\CustomerUserProvider;
use App\Models\Platform\PlatformUser;
use App\Models\User;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        // Customer logins skip manual (admin-added) customers — see CustomerUserProvider.
        Auth::provider('customer-eloquent', function ($app, array $config) {
            return new CustomerUserProvider($app['hash'], $config['model']);
        });

        // The only answer to every dashboard permission check (can(), @can, permission:).
        // Spatie's own check is switched off in config/permission.php: it would run first
        // and say yes to a permission the system admin has removed from the store.
        Gate::before(function ($user, string $ability): ?bool {
            if ($user instanceof User) {
                return PermissionCatalog::has($ability) && app(AccessControl::class)->allows($user, $ability);
            }

            if ($user instanceof PlatformUser) {
                return $user->allows($ability);
            }

            return method_exists($user, 'checkPermissionTo') ? ($user->checkPermissionTo($ability) ?: null) : null;
        });
    }
}
