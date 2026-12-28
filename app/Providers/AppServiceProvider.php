<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Contact;
use App\Models\CreatePage;
use App\Models\GeneralSetting;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\SocialMedia;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One current store per request or command (multi-store platform).
        $this->app->singleton(\App\Platform\MerchantContext::class);
        // Mail server and sender come from the store's own settings (App\Models\StoreSetting), applied
        // when mail is first used, i.e. after the store for this request is known.
        $this->app->afterResolving('mail.manager', fn () => app(\App\Platform\MerchantContext::class)->isPanel() ?: \App\Models\StoreSetting::applyMailConfig());
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Limits of the store's plan (multi-store platform), whichever page or import adds the row.
        \App\Models\User::saving(fn ($user) => app(\App\Subscriptions\PlanLimits::class)->checkStaff($user));
        // A new password ends the account's other logins.
        \App\Models\User::saving(fn ($user) => \App\Access\AdminLoginStamp::passwordChanges($user));
        \App\Models\User::saved(fn ($user) => \App\Access\AdminLoginStamp::passwordChanged($user));
        \App\Models\Product::creating(fn () => app(\App\Subscriptions\PlanLimits::class)->checkProducts());

        // Live site is HTTPS-only: generated URLs (asset(), route(), url()) must never be http://,
        // even if the request reaches PHP as plain HTTP behind a proxy.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        View::composer('*', function ($view) {
            // The system admin panel has no store, so no store name, logo or menu.
            if (app(\App\Platform\MerchantContext::class)->isPanel()) {
                return;
            }
            if (! str_starts_with($view->name(), 'errors.') && ! str_starts_with($view->name(), 'errors::')) {
                $view->with($this->sharedViewData());
            }
        });

        View::composer('backEnd.layouts.master', function ($view) {
            $pendingOrders = $this->safeValue(
                fn () => Order::where('order_status', 1)
                    ->with('customer')
                    ->latest()
                    ->limit(10)
                    ->get(),
                collect()
            );

            $view->with([
                'neworder' => $this->safeValue(
                    fn () => Order::where('order_status', 1)->count(),
                    0
                ),
                'pendingorder' => $pendingOrders,
            ]);
        });

        View::composer('backEnd.order.process', function ($view) {
            $view->with('orderstatus', $this->safeValue(
                fn () => OrderStatus::orderBy('id')->get(),
                collect()
            ));
        });
    }

    private function sharedViewData(): array
    {
        return [
            'generalsetting' => $this->safeValue(fn () => GeneralSetting::current()),
            'contact' => $this->safeValue(fn () => Contact::where('status', 1)->first() ?? Contact::first()),
            'socialicons' => $this->safeValue(fn () => SocialMedia::where('status', 1)->get(), collect()),
            'pages' => $this->safeValue(fn () => CreatePage::where('status', 1)->where('placement', 'top')->get(), collect()),
            'pagesright' => $this->safeValue(fn () => CreatePage::where('status', 1)->where('placement', 'right')->get(), collect()),
            'menucategories' => $this->safeValue(fn () => Category::where('status', 1)
                ->where('parent_id', 0)
                ->with(['subcategories.childcategories'])
                ->displayOrdered()
                ->get(), collect()),
        ];
    }

    private function safeValue(callable $callback, mixed $default = null): mixed
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            return $default;
        }
    }
}
