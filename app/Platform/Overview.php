<?php

namespace App\Platform;

use App\Models\Platform\Merchant;
use App\Models\Platform\SubscriptionPayment;
use App\Subscriptions\StoreState;
use App\Subscriptions\StoreStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The numbers on the first page of the system admin panel. */
class Overview
{
    private ?Collection $statuses = null;

    /** @return array<string, int> each store once: active, expiring, grace, expired, suspended, scheduled */
    public function counts(): array
    {
        $counts = $this->statuses()->countBy(fn (StoreStatus $status) => $status->isExpiringSoon() ? 'expiring' : $status->state->value);

        return array_replace(['active' => 0, 'expiring' => 0, 'grace' => 0, 'expired' => 0, 'suspended' => 0, 'scheduled' => 0], $counts->all());
    }

    /** @return Collection<int, StoreStatus> stores that close soon, the first one first */
    public function endingSoon(): Collection
    {
        return $this->statuses()->filter(fn (StoreStatus $status) => $status->isExpiringSoon() || $status->state === StoreState::Grace)
            ->sortBy(fn (StoreStatus $status) => $status->lastOpenDay())->values();
    }

    /** @return array{month: float, last_month: float, year: float, total: float} approved money, by the day it was approved */
    public function income(): array
    {
        $now = Carbon::now(config('platform.timezone'));
        $between = fn (?Carbon $from, ?Carbon $before) => (float) SubscriptionPayment::where('status', 'approved')
            ->when($from, fn ($query) => $query->where('decided_at', '>=', $this->stored($from)))
            ->when($before, fn ($query) => $query->where('decided_at', '<', $this->stored($before)))->sum('amount');

        return [
            'month' => $between($now->copy()->startOfMonth(), null),
            'last_month' => $between($now->copy()->startOfMonth()->subMonth(), $now->copy()->startOfMonth()),
            'year' => $between($now->copy()->startOfYear(), null),
            'total' => $between(null, null),
        ];
    }

    public function waitingPayments(): int
    {
        return SubscriptionPayment::where('status', 'pending')->count();
    }

    /** @return list<array{name: string, saved: ?Carbon, late: bool, problem: ?string}> the last backup of every database; the job runs once a day */
    public function backups(): array
    {
        return array_map(function (BackupTarget $target) {
            $saved = $target->lastLog('success')?->completed_at;
            $failed = $target->lastLog('failed');

            return [
                'name' => $target->name, 'saved' => $saved, 'late' => $saved === null || $saved->lt(now()->subHours(36)),
                'problem' => $failed && ($saved === null || $failed->completed_at?->gt($saved)) ? $failed->error_message : null,
            ];
        }, BackupTarget::all());
    }

    private function statuses(): Collection
    {
        return $this->statuses ??= collect(StoreStatus::ofAll(Merchant::orderBy('name')->get()));
    }

    /** The database keeps times in the app's own time zone. */
    private function stored(Carbon $time): Carbon
    {
        return $time->copy()->setTimezone(config('app.timezone'));
    }
}
