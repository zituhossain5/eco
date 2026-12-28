<?php

use App\Http\Controllers\Platform\AccountController;
use App\Http\Controllers\Platform\InvitationController;
use App\Http\Controllers\Platform\LoginController;
use App\Http\Controllers\Platform\OverviewController;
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
