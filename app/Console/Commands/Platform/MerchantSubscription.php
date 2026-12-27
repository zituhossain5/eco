<?php

namespace App\Console\Commands\Platform;

use App\Models\Platform\Merchant;
use App\Models\Platform\Subscription;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use App\Subscriptions\SubscriptionProblem;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Shows or changes a store's subscription until the system admin panel has a screen for it (Phase 4).
 *
 *   merchant:subscription shop                                              state and history
 *   merchant:subscription shop --start=2026-12-27 --length="1 year" --reason="Launch date"
 *   merchant:subscription shop --end=2028-01-15 --reason="Agreed by phone"
 *   merchant:subscription shop --renew --reason="Free year"                 next period, after the current one
 *   merchant:subscription shop --expired-access=view_only                   owner may still look after the end date
 *
 * Dates are changed by adding a corrected period; the old one stays in the history.
 */
class MerchantSubscription extends Command
{
    use ReadsSubscriptionOptions;

    protected $signature = 'merchant:subscription
        {slug : Store short name}
        {--start= : First day, e.g. 2026-12-27}
        {--length= : How long from the first day, e.g. "1 year"}
        {--end= : Last day, instead of --length}
        {--no-end : No end date}
        {--trial= : Start a free trial of this length, e.g. "14 days"}
        {--renew : Add the next period instead of changing this one}
        {--period= : Change this period (# from the history) instead of the current one}
        {--plan= : Plan name, or "none" for everything without limits}
        {--grace= : Extra days the store keeps working after the last day}
        {--price= : Price of the period}
        {--expired-access= : After the end date: "closed" (only the subscription page) or "view_only" (owner may look)}
        {--reason= : Why; kept in the history}';

    protected $description = "Show or change a store's subscription dates, plan and extra days";

    private const PERIOD_OPTIONS = ['start', 'length', 'end', 'no-end', 'trial', 'renew', 'plan', 'grace', 'price'];

    public function handle(SubscriptionManager $subscriptions): int
    {
        return $this->guarded(function () use ($subscriptions) {
            $merchant = $this->store($this->argument('slug'));
            $changesPeriod = array_filter(self::PERIOD_OPTIONS, fn ($option) => ! in_array($this->option($option), [null, false], true)) !== [];
            $access = $this->option('expired-access');
            if ($access !== null && ! in_array($access, ['closed', 'view_only'], true)) {
                throw new SubscriptionProblem('--expired-access is "closed" or "view_only".');
            }
            if (! $changesPeriod && $access === null) {
                return $this->show($merchant);
            }

            $change = function () use ($merchant, $subscriptions, $changesPeriod, $access) {
                SubscriptionManager::lock($merchant->id);
                if ($changesPeriod) {
                    $this->changePeriod($merchant, $subscriptions);
                }
                if ($access !== null) {
                    $merchant->update(['expired_access' => $access]);
                }
            };
            if (! StoreStatus::of($merchant)->isLocked() && $this->tryOut($merchant, $change)->isLocked()
                && ! $this->confirm('This closes the store now. Go on?')) {
                $this->line('Nothing was changed.');

                return self::FAILURE;
            }
            DB::connection('platform')->transaction($change);

            return $this->show($merchant->fresh());
        });
    }

    private function changePeriod(Merchant $merchant, SubscriptionManager $subscriptions): void
    {
        $this->onlyOne('length', 'end', 'no-end', 'trial');
        $this->onlyOne('trial', 'renew', 'period');
        $reason = (string) $this->option('reason');
        $grace = $this->option('grace');
        if ($grace !== null && ! ctype_digit($grace)) {
            throw new SubscriptionProblem('--grace is a number of days.');
        }
        if ($this->option('price') !== null && (! is_numeric($this->option('price')) || $this->option('price') < 0)) {
            throw new SubscriptionProblem('--price is a number, 0 or more.');
        }
        $noPlan = $this->option('plan') === 'none';
        $plan = $noPlan ? null : $this->planOption();
        $period = $this->option('period') !== null ? $this->periodOption($merchant) : StoreStatus::of($merchant)->period;

        if ($this->option('renew')) {
            if ($noPlan || $grace !== null || $this->option('no-end')) {
                throw new SubscriptionProblem('--renew keeps the extra days and needs an end. Renew first, then change the new period with --period.');
            }
            if (trim($reason) === '') {
                throw new SubscriptionProblem('Write a reason with --reason. (A store that paid: use merchant:payments --record.)');
            }
            $subscriptions->renew($merchant, $plan, $this->dateOption('start'), $this->dateOption('end') ?? $this->lengthOption(), $this->option('price') ?? 0, $reason, kind: 'manual');

            return;
        }

        if ($this->option('trial') || $period === null) {
            if ($noPlan) {
                throw new SubscriptionProblem('A new period without --plan already has everything.');
            }
            $new = $this->newPeriod();
            $new['price'] = $this->option('price') ?? $new['price'];
            $subscriptions->start($merchant, ...$new, graceDays: (int) $grace, reason: $reason);

            return;
        }

        $changes = array_filter([
            'starts_on' => $this->dateOption('start'),
            'ends_on' => $this->dateOption('end') ?? $this->lengthOption()?->after($this->dateOption('start') ?? $period->starts_on),
            'grace_days' => $grace === null ? null : (int) $grace,
            'plan_id' => $plan?->id,
            'price' => $this->option('price'),
        ], fn ($value) => $value !== null);
        if ($this->option('no-end')) {
            $changes['ends_on'] = null;
        }
        if ($noPlan) {
            $changes['plan_id'] = null;
        }
        $subscriptions->correct($period, $changes, $reason);
    }

    private function periodOption(Merchant $merchant): Subscription
    {
        return $merchant->subscriptions()->inForce()->find($this->option('period'))
            ?? throw new SubscriptionProblem("Store {$merchant->slug} has no current period #{$this->option('period')}.");
    }

    /** What the store would be after the change; nothing is kept. */
    private function tryOut(Merchant $merchant, Closure $change): StoreStatus
    {
        $db = DB::connection('platform');
        $db->beginTransaction();
        try {
            $change();

            return StoreStatus::of($merchant->fresh());
        } finally {
            $db->rollBack();
            $merchant->refresh();
        }
    }

    private function show(Merchant $merchant): int
    {
        $status = StoreStatus::of($merchant);
        $this->info($this->describe($status));
        $this->line('After the end date: '.($merchant->expired_access === 'view_only' ? 'the owner can look at the dashboard but change nothing.' : 'only the subscription page opens.'));
        if ($merchant->suspend_reason) {
            $this->line("Suspended: {$merchant->suspend_reason}");
        }

        $periods = $merchant->subscriptions()->with(['plan', 'replacedBy'])->orderBy('id')->get();
        $this->table(['#', 'From', 'To', 'Extra days', 'Plan', 'Price', 'Kind', 'Reason'], $periods->map(fn ($period) => [
            $period->id, $period->starts_on, $period->ends_on ?? 'no end date', $period->grace_days, $period->plan?->name ?? '-', $period->price, $period->kind,
            $period->reason.($period->replacedBy ? " (replaced by #{$period->replacedBy->id})" : ''),
        ]));

        return self::SUCCESS;
    }
}
