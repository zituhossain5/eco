<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\ActivityLog;
use App\Models\Platform\Merchant;
use App\Models\Platform\MerchantDomain;
use App\Models\Platform\Plan;
use App\Platform\Activity;
use App\Platform\Invitations;
use App\Platform\StoreCreator;
use App\Platform\StoreDomains;
use App\Platform\StoreUsage;
use App\Subscriptions\StoreStatus;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Stores: list, create, details, domains. */
class StoreController extends PanelController
{
    use ReadsPeriodForm;

    private const PER_PAGE = 25;

    /** Filters of the list; "expiring" is an active store that ends soon. */
    public const FILTERS = [
        'active' => 'Active', 'expiring' => 'Expiring soon', 'grace' => 'Extra days', 'expired' => 'Expired',
        'suspended' => 'Suspended', 'scheduled' => 'Not started',
    ];

    public function index(Request $request)
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $filter = array_key_exists((string) $request->string('state'), self::FILTERS) ? (string) $request->string('state') : '';

        $stores = Merchant::with('domains')->orderBy('name')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('slug', 'like', $like)
                    ->orWhereHas('domains', fn ($domain) => $domain->where('host', 'like', $like)));
            })->get();
        // The state comes from today's date, so it is worked out here and not in the query.
        $statuses = collect(StoreStatus::ofAll($stores))->filter(fn (StoreStatus $status) => match ($filter) {
            '' => true,
            'expiring' => $status->isExpiringSoon(),
            default => $status->state->value === $filter,
        });
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('platform.stores.index', [
            'statuses' => new LengthAwarePaginator($statuses->forPage($page, self::PER_PAGE), $statuses->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => array_filter(['q' => $search, 'state' => $filter])]),
            'search' => $search, 'filter' => $filter, 'filters' => self::FILTERS,
        ]);
    }

    public function create()
    {
        return view('platform.stores.create', ['plans' => Plan::where('is_active', true)->orderBy('price')->get(), 'today' => StoreStatus::today(), 'domain' => config('platform.domain')]);
    }

    public function store(Request $request, StoreCreator $creator, Invitations $invitations)
    {
        $input = $request->validate([
            'name' => 'required|string|max:255', 'slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/'],
            'database' => 'required|string|max:64', 'custom_domain' => 'nullable|string|max:253',
            'owner_name' => 'required|string|max:255', 'owner_email' => 'required|string|email|max:191',
            'plan_id' => ['nullable', Rule::exists(Plan::class, 'id')->where('is_active', true)],
            'expired_access' => 'required|in:closed,view_only',
        ] + $this->periodRules(), ['slug.regex' => 'Use only a-z, 0-9 and dashes.'] + $this->periodMessages());

        // Building about 130 tables can take longer than a normal page.
        set_time_limit(600);
        ignore_user_abort(true);

        [$merchant, $ownerId] = $this->guarded(function () use ($input, $creator) {
            $plan = isset($input['plan_id']) ? Plan::findOrFail($input['plan_id']) : null;

            return $creator->create(
                $input['slug'], trim($input['name']), $input['database'],
                StoreCreator::hosts([$input['slug'].'.'.config('platform.domain'), (string) ($input['custom_domain'] ?? '')]),
                $this->newPeriod($input, $plan) + ['plan' => $plan, 'by' => $this->me()],
                // Nobody knows this password; the owner chooses one with the link.
                ['name' => $input['owner_name'], 'email' => mb_strtolower($input['owner_email']), 'password' => Str::random(40)],
                $input['expired_access'],
            );
        });
        $email = mb_strtolower($input['owner_email']);
        $link = $invitations->forStoreUser($merchant, $ownerId, $email, $this->me());

        return $this->withLink(redirect()->route('platform.stores.show', $merchant), "The store {$merchant->name} is ready.", $link, $email, $merchant->name);
    }

    public function show(Merchant $merchant, StoreUsage $usage)
    {
        return view('platform.stores.show', [
            'status' => StoreStatus::of($merchant),
            'domains' => $merchant->domains()->orderByDesc('is_primary')->orderBy('id')->get(),
            'usage' => rescue(fn () => $usage->of($merchant)),
            'activity' => $this->me()->allows('platform.logs.view') ? ActivityLog::where('merchant_id', $merchant->id)->latest('id')->limit(8)->get() : null,
        ]);
    }

    public function update(Request $request, Merchant $merchant, Activity $activity)
    {
        $merchant->fill($request->validate(['name' => 'required|string|max:255', 'expired_access' => 'required|in:closed,view_only']));
        if ($merchant->isDirty()) {
            DB::connection('platform')->transaction(function () use ($merchant, $activity) {
                $activity->record('store.updated', $merchant, $merchant->name, array_intersect_key($merchant->getOriginal(), $merchant->getDirty()), $merchant->getDirty());
                $merchant->save();
            });
        }

        return redirect()->route('platform.stores.show', $merchant)->with('success', 'Saved.');
    }

    public function addDomain(Request $request, Merchant $merchant, StoreDomains $domains)
    {
        $host = $request->validate(['host' => 'required|string|max:253'])['host'];
        $this->guarded(fn () => $domains->add($merchant, $host));

        return redirect()->route('platform.stores.show', $merchant)->with('success', 'Domain added. It works as soon as it points to this server and has an SSL certificate in cPanel.');
    }

    public function mainDomain(Merchant $merchant, MerchantDomain $domain, StoreDomains $domains)
    {
        $this->guarded(fn () => $domains->makeMain($merchant, $domain));

        return redirect()->route('platform.stores.show', $merchant)->with('success', "{$domain->host} is the main domain now.");
    }

    public function removeDomain(Merchant $merchant, MerchantDomain $domain, StoreDomains $domains)
    {
        $this->guarded(fn () => $domains->remove($merchant, $domain));

        return redirect()->route('platform.stores.show', $merchant)->with('success', "{$domain->host} is removed from this store.");
    }
}
