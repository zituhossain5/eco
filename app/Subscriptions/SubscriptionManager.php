<?php

namespace App\Subscriptions;

use App\Models\Platform\Merchant;
use App\Models\Platform\Plan;
use App\Models\Platform\PlatformUser;
use App\Models\Platform\Subscription;
use App\Platform\Activity;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The only place that writes subscription periods and suspension. Periods are added, never
 * changed: correct() adds a row that replaces the old one. Each change locks the store's row
 * first, so two changes at the same moment follow each other.
 *
 * It knows nothing about payments (PaymentDesk calls renew()), so an online gateway can be
 * added later without touching the lock.
 */
class SubscriptionManager
{
    public function __construct(private readonly Activity $activity)
    {
    }

    /**
     * A period with chosen dates.
     *
     * @param  Length|string|null  $length  how long, or the last day ("YYYY-MM-DD"), or null for no end date
     */
    public function start(
        Merchant $merchant, string $startsOn, Length|string|null $length, ?Plan $plan = null, int $graceDays = 0,
        float|string|null $price = null, string $kind = 'manual', ?string $reason = null, ?PlatformUser $by = null,
    ): Subscription {
        if ($kind !== 'paid') {
            $reason = $this->reason($reason);
        }

        return $this->locked($merchant, fn () => $this->add([
            'merchant_id' => $merchant->getKey(),
            'plan_id' => $plan?->getKey(),
            'starts_on' => $startsOn,
            'ends_on' => $length instanceof Length ? $length->after($startsOn) : $length,
            'grace_days' => $graceDays,
            'price' => $price ?? $plan?->price ?? 0,
            'kind' => $kind,
            'reason' => $reason,
            'created_by' => $by?->getKey(),
        ]));
    }

    /**
     * The next paid period. Before the store expires (extra days included) it continues from
     * the current end date, so no day is lost; after that it starts today. Plan and extra days
     * stay as they were unless given.
     */
    public function renew(
        Merchant $merchant, ?Plan $plan = null, ?string $startsOn = null, Length|string|null $length = null,
        float|string|null $price = null, ?string $reason = null, ?PlatformUser $by = null, string $kind = 'paid',
    ): Subscription {
        return $this->locked($merchant, function () use ($merchant, $plan, $startsOn, $length, $price, $reason, $by, $kind) {
            $last = Subscription::with('plan')->where('merchant_id', $merchant->getKey())->inForce()
                ->orderByRaw('ends_on IS NULL DESC')->orderByDesc('ends_on')->first();
            if ($last && $last->ends_on === null) {
                throw new SubscriptionProblem('This store has no end date, so there is nothing to renew. Set an end date first.');
            }

            $plan ??= $last?->plan;
            $length ??= $plan?->length() ?? Length::parse(config('platform.subscription.default_length'));
            $today = StoreStatus::today();
            $continues = $last !== null && StoreStatus::addDays($last->ends_on, $last->grace_days) >= $today;
            // "One year more" is counted from the current end date: ends 27 Dec → 27 Dec next year.
            $from = $startsOn ?? ($continues ? $last->ends_on : $today);

            return $this->add([
                'merchant_id' => $merchant->getKey(),
                'plan_id' => $plan?->getKey(),
                'starts_on' => $startsOn === null && $continues ? StoreStatus::addDays($last->ends_on, 1) : $from,
                'ends_on' => $length instanceof Length ? $length->after(self::day($from)) : $length,
                'grace_days' => $last?->grace_days ?? 0,
                'price' => $price ?? $plan?->price ?? $last?->price ?? 0,
                'kind' => $kind,
                'reason' => $reason,
                'created_by' => $by?->getKey(),
            ]);
        });
    }

    /**
     * Replaces a period: other dates, extra days, plan or price. The old row stays as history.
     *
     * @param  array{starts_on?: string, ends_on?: ?string, grace_days?: int, plan_id?: ?int, price?: float|string}  $changes
     */
    public function correct(Subscription $period, array $changes, string $reason, ?PlatformUser $by = null): Subscription
    {
        $reason = $this->reason($reason);
        $changes = array_intersect_key($changes, array_flip(['starts_on', 'ends_on', 'grace_days', 'plan_id', 'price']));

        return $this->locked($period->merchant, function () use ($period, $changes, $reason, $by) {
            if ($period->replacedBy()->exists()) {
                throw new SubscriptionProblem('This period has already been replaced by a newer one.');
            }

            return $this->add($changes + $period->only(['merchant_id', 'plan_id', 'starts_on', 'ends_on', 'grace_days', 'price']) + [
                'kind' => 'extension', 'reason' => $reason, 'replaces_id' => $period->getKey(), 'created_by' => $by?->getKey(),
            ]);
        });
    }

    /** Locks the store by hand, whatever its dates say. Only reactivate() lifts it. */
    public function suspend(Merchant $merchant, string $reason): void
    {
        $reason = $this->reason($reason);
        DB::connection('platform')->transaction(function () use ($merchant, $reason) {
            $merchant->update(['status' => 'suspended', 'suspended_at' => now(), 'suspend_reason' => $reason]);
            $this->activity->record('store.suspended', $merchant, new: ['reason' => $reason]);
        });
    }

    public function reactivate(Merchant $merchant): void
    {
        DB::connection('platform')->transaction(function () use ($merchant) {
            $old = ['reason' => $merchant->suspend_reason];
            $merchant->update(['status' => 'active', 'suspended_at' => null, 'suspend_reason' => null]);
            $this->activity->record('store.reactivated', $merchant, old: $old);
        });
    }

    private function add(array $row): Subscription
    {
        $row['starts_on'] = self::day($row['starts_on']);
        $row['ends_on'] = $row['ends_on'] === null ? null : self::day($row['ends_on']);
        if ($row['ends_on'] !== null && $row['ends_on'] < $row['starts_on']) {
            throw new SubscriptionProblem("The end date {$row['ends_on']} is before the start date {$row['starts_on']}.");
        }
        if ($row['grace_days'] < 0 || $row['grace_days'] > 365) {
            throw new SubscriptionProblem('Extra days must be between 0 and 365.');
        }

        $clash = Subscription::where('merchant_id', $row['merchant_id'])->inForce()
            ->when($row['replaces_id'] ?? null, fn ($query, $id) => $query->whereKeyNot($id))
            ->when($row['ends_on'], fn ($query, $end) => $query->where('starts_on', '<=', $end))
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $row['starts_on']))
            ->first();
        if ($clash) {
            throw new SubscriptionProblem("These dates overlap period #{$clash->id} ({$clash->starts_on} to ".($clash->ends_on ?? 'no end date').').');
        }

        $period = Subscription::create($row);
        $this->log($period);

        return $period;
    }

    private function log(Subscription $period): void
    {
        $show = fn (Subscription $period) => [
            'starts_on' => $period->starts_on, 'ends_on' => $period->ends_on, 'grace_days' => $period->grace_days,
            'plan' => $period->plan?->name, 'price' => (string) $period->price,
        ];
        $new = $show($period);
        $old = $period->replaces_id ? $show(Subscription::findOrFail($period->replaces_id)) : [];
        if ($old) {
            // Only what is different.
            $new = array_filter($new, fn ($value, $key) => $value !== $old[$key], ARRAY_FILTER_USE_BOTH);
            $old = array_intersect_key($old, $new);
        }
        $this->activity->record($period->replaces_id ? 'subscription.corrected' : 'subscription.added', $period->merchant, "#{$period->id}", $old,
            $new + array_filter(['kind' => $period->replaces_id ? null : $period->kind, 'reason' => $period->reason]));
    }

    /**
     * Makes other changes to this store wait. Must be the first query of a transaction: MySQL
     * fixes what a transaction can see at its first normal read, so a read before the lock would
     * miss a period that somebody else just added.
     */
    public static function lock(int $merchantId): void
    {
        Merchant::whereKey($merchantId)->lockForUpdate()->firstOrFail();
    }

    private function locked(Merchant $merchant, Closure $change): Subscription
    {
        return DB::connection('platform')->transaction(function () use ($merchant, $change) {
            self::lock($merchant->getKey());

            return $change();
        });
    }

    /** Refuses anything that is not a real day written as YYYY-MM-DD. */
    public static function day(string $day): string
    {
        if (! CarbonImmutable::hasFormat($day, 'Y-m-d') || CarbonImmutable::parse($day, 'UTC')->toDateString() !== $day) {
            throw new SubscriptionProblem("\"{$day}\" is not a date. Write it like 2027-12-27.");
        }

        return $day;
    }

    private function reason(?string $reason): string
    {
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new SubscriptionProblem('Write a reason; it is kept in the history.');
        }

        return mb_substr($reason, 0, 500);
    }
}
