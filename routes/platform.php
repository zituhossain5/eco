<?php

use App\Http\Controllers\Platform\AccountController;
use App\Http\Controllers\Platform\ActivityController;
use App\Http\Controllers\Platform\InvitationController;
use App\Http\Controllers\Platform\LoginController;
use App\Http\Controllers\Platform\OverviewController;
use App\Http\Controllers\Platform\PaymentController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\SettingsController;
use App\Http\Controllers\Platform\StoreAccessController;
use App\Http\Controllers\Platform\StoreController;
use App\Http\Controllers\Platform\StoreStaffController;
use App\Http\Controllers\Platform\StoreSubscriptionController;
use App\Http\Controllers\Platform\StoreSupportController;
use App\Http\Controllers\Platform\SystemStaffController;
use App\Http\Controllers\Platform\TwoFactorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| System admin panel: admin.<platform domain>/system
|--------------------------------------------------------------------------
|
| Middleware group "platform" (bootstrap/app.php): 404 on every other address, and
| PanelAccess in front of every page. A new route must also be added to
| App\Access\SystemPermissions, with what it needs; until then it is refused.
|
*/

Route::controller(LoginController::class)->group(function () {
    Route::get('login', 'show')->name('login');
    Route::post('login', 'store')->name('login.store');
    Route::post('logout', 'destroy')->name('logout');
});

Route::controller(TwoFactorController::class)->group(function () {
    Route::get('two-factor', 'show')->name('two-factor');
    Route::post('two-factor', 'store')->name('two-factor.store');
    Route::get('two-factor/setup', 'setup')->name('two-factor.setup');
    Route::post('two-factor/setup', 'confirm')->name('two-factor.confirm');
});

Route::controller(InvitationController::class)->middleware('throttle:30,1')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
    Route::get('invitation/{token}', 'show')->name('invitation.show');
    Route::post('invitation/{token}', 'store')->name('invitation.store');
});

Route::get('/', OverviewController::class)->name('overview');

Route::controller(AccountController::class)->group(function () {
    Route::get('account', 'show')->name('account');
    Route::put('account/password', 'password')->middleware('throttle:10,1')->name('account.password');
    Route::post('account/recovery-codes', 'recoveryCodes')->middleware('throttle:10,1')->name('account.recovery-codes');
});

Route::resource('plans', PlanController::class)->only(['index', 'create', 'store', 'edit', 'update'])->whereNumber('plan');

Route::controller(PaymentController::class)->prefix('payments')->name('payments.')->whereNumber('payment')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{payment}', 'show')->name('show');
    Route::post('{payment}/approve', 'approve')->name('approve');
    Route::post('{payment}/reject', 'reject')->name('reject');
});

Route::controller(SystemStaffController::class)->prefix('staff')->name('staff.')->whereNumber('platformUser')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('create', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('{platformUser}/edit', 'edit')->name('edit');
    Route::put('{platformUser}', 'update')->name('update');
    Route::post('{platformUser}/link', 'link')->name('link');
    Route::post('{platformUser}/reset-two-factor', 'resetTwoFactor')->name('reset-two-factor');
});

Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
Route::get('log', ActivityController::class)->name('log');

Route::prefix('stores')->name('stores.')->group(function () {
    Route::controller(StoreController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
    });

    // {domain} and {subscription} are looked up inside {merchant}, so an id of another store is a 404.
    Route::prefix('{merchant}')->scopeBindings()->whereNumber(['merchant', 'domain', 'subscription', 'user'])->group(function () {
        Route::controller(StoreController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
            Route::post('domains', 'addDomain')->name('domains.store');
            Route::put('domains/{domain}/main', 'mainDomain')->name('domains.main');
            Route::delete('domains/{domain}', 'removeDomain')->name('domains.destroy');
        });
        Route::controller(StoreSubscriptionController::class)->group(function () {
            Route::get('subscription', 'show')->name('subscription');
            Route::post('periods', 'addPeriod')->name('periods.store');
            Route::put('periods/{subscription}', 'correctPeriod')->name('periods.update');
            Route::post('suspend', 'suspend')->name('suspend');
            Route::post('reactivate', 'reactivate')->name('reactivate');
            Route::post('payments', 'recordPayment')->name('payments.store');
        });
        Route::controller(StoreAccessController::class)->group(function () {
            Route::get('access', 'show')->name('access');
            Route::put('access', 'update')->name('access.update');
            Route::post('access/reset', 'reset')->name('access.reset');
            Route::put('plan', 'plan')->name('plan');
        });
        Route::controller(StoreStaffController::class)->prefix('staff')->group(function () {
            Route::get('/', 'index')->name('staff');
            Route::post('/', 'store')->name('staff.store');
            Route::put('{user}', 'update')->name('staff.update');
            Route::post('{user}/link', 'link')->name('staff.link');
        });
        Route::post('support', StoreSupportController::class)->name('support');
    });
});
