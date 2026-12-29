<?php

namespace App\Platform;

use App\Access\AdminLoginStamp;
use App\Models\Platform\Merchant;
use App\Models\Platform\PlatformUser;
use App\Models\Platform\SupportLogin;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Log in as merchant": a system account works in a store's dashboard as its owner, for at most
 * an hour. The panel makes a link that works once, within two minutes, in that store only. The
 * visit is read from the database on every request, so it stops at once when the system account
 * is switched off, loses the permission, or gets a new password or second step (PlatformUser).
 *
 * What it can never do is listed here: passwords, keys, accounts, and payments for the platform.
 */
class SupportSession
{
    public const LINK_SECONDS = 120;

    public const MINUTES = 60;

    /** Store permissions a visit does not have. Accounts are changed on the panel, by a system admin. */
    private const CLOSED = [
        'settings.email', 'settings.payment_gateways', 'settings.sms_gateway', 'settings.courier', 'settings.facebook_capi', 'settings.fraud_api',
        'staff.create', 'staff.edit', 'staff.deactivate', 'roles.create', 'roles.edit', 'roles.delete', 'hr_employees.edit',
        'customers.login_as',
    ];

    /** Open again when a system admin visits: roles, and which role or permissions somebody has (UserController::update). */
    private const OPEN_FOR_ADMIN = ['staff.edit', 'roles.create', 'roles.edit', 'roles.delete'];

    /** Closed whatever permission they need. */
    private const CLOSED_ROUTES = ['change_password', 'new_password', 'admin.subscription.pay', 'users.link', 'admin.backups.database'];

    /** Form fields that set a password or a key, on pages that are open otherwise. */
    private const SECRET_FIELDS = '/password|passwd|secret|access_token|refresh_token|api_?key|api_?token/i';

    /** Old pages that change or export something with a plain link. */
    private const CHANGING_LINKS = '/(delete|destroy|\.assign|order\.status|bulk_courier|export|export\.pdf)$/';

    private const SESSION = 'support.login';

    private const REQUEST_KEY = 'support.login';

    public function __construct(private readonly MerchantContext $merchants, private readonly Activity $activity)
    {
    }

    /** The one-time address in the store; opening it starts the visit. */
    public function link(Merchant $merchant, PlatformUser $by, string $reason): string
    {
        // Not in the constructor: StoreAccounts needs AccessControl, which needs this class.
        $owner = app(StoreAccounts::class)->mainOwner($merchant)
            ?? throw new PlatformProblem('This store has no active owner account. Add one under Accounts first.');

        $token = Str::random(48);
        SupportLogin::create([
            'merchant_id' => $merchant->getKey(), 'platform_user_id' => $by->getKey(), 'store_user_id' => $owner->getKey(),
            'reason' => $reason, 'token_hash' => hash('sha256', $token), 'token_expires_at' => now()->addSeconds(self::LINK_SECONDS),
        ]);

        return Platform::url((string) $merchant->linkHost(), "/admin/support/{$token}");
    }

    /** False when the link is used, too old, for another store, or its maker may no longer do this. */
    public function start(Request $request, string $token): bool
    {
        $merchant = $this->merchants->current();
        $visit = SupportLogin::where('token_hash', hash('sha256', $token))->where('merchant_id', $merchant?->getKey())
            ->whereNull('started_at')->whereNull('ended_at')->where('token_expires_at', '>', now())->first();
        $owner = $visit ? User::find($visit->store_user_id) : null;
        if (! $owner || (int) $owner->status !== 1 || ! $this->mayContinue($visit)) {
            return false;
        }
        $times = ['started_at' => now(), 'ends_at' => now()->addMinutes(self::MINUTES), 'ip' => $request->ip()];
        if (SupportLogin::whereKey($visit->getKey())->whereNull('started_at')->update($times) !== 1) {
            return false; // opened twice at the same moment
        }

        $this->leave($request); // a visit or a login that was still open in this browser
        Auth::guard('admin')->login($owner);
        AdminLoginStamp::put($request, $owner);
        $request->session()->put(self::SESSION, $visit->getKey());
        $request->attributes->remove(self::REQUEST_KEY);
        $this->activity->record('support.started', $merchant, $owner->email, new: ['reason' => $visit->reason]);

        return true;
    }

    /** The visit this browser is on, or null for an ordinary login. */
    public function current(): ?SupportLogin
    {
        $visit = $this->visit(request());

        return $visit && $visit->ended_at === null && $visit->ends_at?->isFuture() && $this->mayContinue($visit) ? $visit : null;
    }

    /** This login began as a visit, and the visit is over. */
    public function isOver(Request $request): bool
    {
        return $request->hasSession() && $request->session()->has(self::SESSION) && $this->current() === null;
    }

    /**
     * Logs out of the store here only: the owner's own logins and "remember me" stay as they are.
     *
     * @return ?SupportLogin the visit that ended, if this was one
     */
    public function leave(Request $request): ?SupportLogin
    {
        $visit = $this->visit($request);
        if ($visit && SupportLogin::whereKey($visit->getKey())->whereNull('ended_at')->update(['ended_at' => now()]) === 1) {
            $this->activity->record('support.ended', $visit->merchant, actor: $visit->platformUser, viaSupport: true);
        }
        Auth::guard('admin')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->attributes->remove(self::REQUEST_KEY);

        return $visit;
    }

    public function closesPermission(string $permission): bool
    {
        return in_array($permission, self::CLOSED, true) && $this->current() !== null
            && ! ($this->isByAdmin() && in_array($permission, self::OPEN_FOR_ADMIN, true));
    }

    /** A visit by a system admin, who may change every role and permission of a store. */
    public function isByAdmin(): bool
    {
        return (bool) $this->current()?->platformUser->isAdmin();
    }

    /**
     * The Google Drive connection for the backups of all databases is kept in the store from before
     * the platform, so there a system admin can connect it again.
     */
    public function opensBackups(): bool
    {
        return $this->merchants->current()?->storage_key === null && $this->isByAdmin();
    }

    public function closesRoute(?string $route): bool
    {
        return in_array($route, self::CLOSED_ROUTES, true) && $this->current() !== null;
    }

    /** A form that would set a password or a key. */
    public function setsSecret(Request $request): bool
    {
        if ($request->isMethodSafe()) {
            return false;
        }
        foreach (Arr::dot($request->all()) as $field => $value) {
            if (preg_match(self::SECRET_FIELDS, (string) $field) && filled($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Everything done during a visit goes to the activity log; looking at pages does not. A page
     * that broke may have saved something before, so it gets its own line.
     */
    public function log(Request $request, Response $response): void
    {
        $route = (string) $request->route()?->getName();
        $failed = $response->isServerError();
        // A form that came back with "this field is required" saved nothing.
        $refused = $response instanceof RedirectResponse && in_array('errors', $response->getSession()?->get('_flash.new') ?? [], true);
        if (! $failed && ($refused || $response->isClientError())) {
            return;
        }
        $changes = ! $request->isMethodSafe() || $request->has('export') || preg_match(self::CHANGING_LINKS, $route);
        if (! $changes || str_contains($route, '.cart') || $route === 'admin.dashboard.dismiss_new_orders_popup') {
            return; // filling the cart of an order form is not a change yet
        }
        $this->activity->record($failed ? 'support.failed' : 'support.saved', $this->merchants->current(), $route, new: ['address' => '/'.$request->path()]);
    }

    private function mayContinue(SupportLogin $visit): bool
    {
        $by = $visit->platformUser;

        return $by !== null && $by->is_active && $by->allows('platform.support.login');
    }

    /** Read once per request. */
    private function visit(Request $request): ?SupportLogin
    {
        $merchant = $this->merchants->current();
        $id = $merchant && $request->hasSession() ? $request->session()->get(self::SESSION) : null;
        if ($id === null) {
            return null;
        }
        $visit = $request->attributes->get(self::REQUEST_KEY);
        if (! $visit instanceof SupportLogin || $visit->getKey() !== $id) {
            $visit = SupportLogin::with('platformUser')->where('merchant_id', $merchant->getKey())->find($id);
            $request->attributes->set(self::REQUEST_KEY, $visit);
        }

        return $visit;
    }
}
