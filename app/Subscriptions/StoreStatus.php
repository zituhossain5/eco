<?php

namespace App\Subscriptions;

use App\Models\Platform\Merchant;
use App\Models\Platform\Subscription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Whether a store is open, worked out from its periods and today's date in Asia/Dhaka.
 * Never saved or cached: a store locks at 00:00 after its last day without any cron job.
 */
final class StoreStatus
{
    /**
     * @param  ?Subscription  $period  the period that counts now: the running one, else the last one that ended, else the next one
     * @param  ?string  $coveredUntil  last paid day, joined over periods that follow each other; null = no end date (or no period)
     * @param  ?string  $nextStart  first day of the next period, when the store is closed until then
     */
    private function __construct(
        public readonly Merchant $merchant,
        public readonly StoreState $state,
        public readonly string $today,
        public readonly ?Subscription $period,
        public readonly ?string $coveredUntil,
        public readonly ?string $nextStart,
    ) {
    }

    public static function today(?CarbonInterface $now = null): string
    {
        return CarbonImmutable::instance($now ?? now())->setTimezone(config('platform.timezone'))->toDateString();
    }

    /** $day plus or minus whole days. Days are plain strings, so no time zone is involved. */
    public static function addDays(string $day, int $days): string
    {
        return CarbonImmutable::parse($day, 'UTC')->addDays($days)->toDateString();
    }

    public static function of(Merchant $merchant, ?CarbonInterface $now = null): self
    {
        return self::ofAll(new EloquentCollection([$merchant]), $now)[$merchant->getKey()];
    }

    /**
     * @param  EloquentCollection<int, Merchant>  $merchants
     * @return array<int, self> by merchant id, in the same order
     */
    public static function ofAll(EloquentCollection $merchants, ?CarbonInterface $now = null): array
    {
        $today = self::today($now);
        $periods = Subscription::with('plan')->whereIn('merchant_id', $merchants->modelKeys())->inForce()
            ->orderBy('starts_on')->orderBy('id')->get()->groupBy('merchant_id');

        return $merchants->mapWithKeys(fn (Merchant $merchant) => [
            $merchant->getKey() => self::from($merchant, $periods->get($merchant->getKey()) ?? collect(), $today),
        ])->all();
    }

    private static function from(Merchant $merchant, Collection $periods, string $today): self
    {

        $running = $periods->last(fn ($p) => $p->starts_on <= $today && ($p->ends_on === null || $p->ends_on >= $today));
        $ended = $periods->filter(fn ($p) => $p->ends_on !== null && $p->ends_on < $today)->sortBy('ends_on')->last();
        $next = $periods->first(fn ($p) => $p->starts_on > $today);

        [$state, $period] = match (true) {
            $running !== null => [StoreState::Active, $running],
            $ended !== null && self::addDays($ended->ends_on, $ended->grace_days) >= $today => [StoreState::Grace, $ended],
            $ended !== null => [StoreState::Expired, $ended],
            $next !== null => [StoreState::Scheduled, $next],
            default => [StoreState::Expired, null],
        };

        return new self(
            $merchant,
            $merchant->isActive() ? $state : StoreState::Suspended,
            $today,
            $period,
            $period ? self::joinedEnd($period, $periods) : null,
            $running === null ? $next?->starts_on : null,
        );
    }

    /** Follows periods that start the day after the one before ends. */
    private static function joinedEnd(Subscription $period, Collection $periods): ?string
    {
        $end = $period->ends_on;
        foreach ($periods as $next) {
            if ($end === null) {
                break;
            }
            if ($next->starts_on > $period->starts_on && $next->starts_on <= self::addDays($end, 1) && ($next->ends_on === null || $next->ends_on > $end)) {
                $end = $next->ends_on;
            }
        }

        return $end;
    }

    public function isLocked(): bool
    {
        return ! in_array($this->state, [StoreState::Active, StoreState::Grace], true);
    }

    /** Locked, but the store owner may still look at everything (merchants.expired_access). */
    public function isViewOnly(): bool
    {
        return $this->state === StoreState::Expired && $this->merchant->expired_access === 'view_only';
    }

    /** Days after today until the last paid day: 0 on the last day, negative after it, null without an end date. */
    public function daysLeft(): ?int
    {
        return $this->coveredUntil === null ? null
            : (int) CarbonImmutable::parse($this->today, 'UTC')->diffInDays(CarbonImmutable::parse($this->coveredUntil, 'UTC'), false);
    }

    /** Only a label on an active store. */
    public function isExpiringSoon(): bool
    {
        return $this->state === StoreState::Active && $this->daysLeft() !== null && $this->daysLeft() <= config('platform.subscription.expiring_soon_days');
    }

    /** The last day the store works, with the extra days; null without an end date. */
    public function lastOpenDay(): ?string
    {
        return $this->coveredUntil === null ? null : self::addDays($this->coveredUntil, $this->period->grace_days);
    }
}
