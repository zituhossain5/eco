<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\Merchant;
use App\Models\Platform\Subscription;
use App\Models\Platform\SubscriptionPayment;
use App\Subscriptions\PaymentDesk;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Dates, lock and payments of one store. */
class StoreSubscriptionController extends PanelController
{
    use ReadsPeriodForm;

    public function show(Merchant $merchant)
    {
        $status = StoreStatus::of($merchant);
        $periods = $merchant->subscriptions()->with(['plan', 'replacedBy'])->orderByDesc('id')->get();

        return view('platform.stores.subscription', [
            'status' => $status,
            'periods' => $periods,
            // The one that counts now, and every later one: a wrong date on an early renewal is there.
            'changeable' => $periods->filter(fn (Subscription $period) => ! $period->replacedBy
                && ($period->is($status->period) || $period->ends_on === null || $period->ends_on >= $status->today))->sortBy('starts_on'),
            'payments' => $this->me()->allows('platform.payments.view')
                ? SubscriptionPayment::where('merchant_id', $merchant->id)->with('subscription')->latest('id')->limit(50)->get() : null,
            'methods' => config('platform.subscription.methods'),
            // A new period starts the day after the last paid day, or today.
            'nextStart' => max($status->coveredUntil ? StoreStatus::addDays($status->coveredUntil, 1) : $status->today, $status->today),
        ]);
    }

    public function addPeriod(Request $request, Merchant $merchant, SubscriptionManager $subscriptions)
    {
        $input = $request->validate($this->periodRules() + ['reason' => 'required|string|max:500'], $this->periodMessages());
        $last = StoreStatus::of($merchant)->period;
        $this->guarded(fn () => $subscriptions->start($merchant, ...$this->newPeriod($input, $last?->plan) + [
            'plan' => $last?->plan, 'graceDays' => $last?->grace_days ?? 0, 'reason' => $input['reason'], 'by' => $this->me(),
        ]));

        return $this->back($merchant, 'The period is added.');
    }

    public function correctPeriod(Request $request, Merchant $merchant, Subscription $subscription, SubscriptionManager $subscriptions)
    {
        $input = $request->validate([
            'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on',
            'grace_days' => 'required|integer|min:0|max:365', 'reason' => 'required|string|max:500',
        ], ['ends_on.after_or_equal' => 'The last day cannot be before the first day.']);
        $this->checkCorrection($subscription, $input['starts_on'], $input['ends_on'] ?? null, (int) $input['grace_days']);
        $this->guarded(fn () => $subscriptions->correct($subscription, [
            'starts_on' => $input['starts_on'], 'ends_on' => $input['ends_on'] ?? null, 'grace_days' => (int) $input['grace_days'],
        ], $input['reason'], $this->me()));

        return $this->back($merchant, 'The dates are changed. They count from now on.');
    }

    public function suspend(Request $request, Merchant $merchant, SubscriptionManager $subscriptions)
    {
        $reason = $request->validate(['reason' => 'required|string|max:500'])['reason'];
        $this->guarded(fn () => $subscriptions->suspend($merchant, $reason));

        return redirect()->route('platform.stores.show', $merchant)->with('success', "{$merchant->name} is suspended: the shop is closed and nobody can work in the dashboard.");
    }

    public function reactivate(Merchant $merchant, SubscriptionManager $subscriptions)
    {
        $subscriptions->reactivate($merchant);
        $locked = StoreStatus::of($merchant->refresh())->isLocked();

        return redirect()->route('platform.stores.show', $merchant)->with($locked ? 'warning' : 'success',
            $locked ? 'The store is no longer suspended, but it stays closed because of its dates.' : "{$merchant->name} is open again.");
    }

    public function recordPayment(Request $request, Merchant $merchant, PaymentDesk $desk)
    {
        $input = $request->validate([
            'method' => ['required', Rule::in(array_keys(config('platform.subscription.methods')))],
            'amount' => 'required|numeric|gt:0|max:99999999',
            'transaction_id' => 'nullable|required_unless:method,cash|string|max:100',
            'note' => 'nullable|string|max:500',
        ], ['transaction_id.required_unless' => 'Write the transaction ID, except for cash.']);
        $payment = $this->guarded(fn () => $desk->record($merchant, $input['method'], $input['amount'], $input['transaction_id'] ?? null, $this->me(), $input['note'] ?? null));

        return $this->back($merchant, 'The payment is saved. The store is paid until '.\Carbon\Carbon::parse($payment->subscription->ends_on)->format('j M Y').'.');
    }

    private function back(Merchant $merchant, string $message)
    {
        return redirect()->route('platform.stores.subscription', $merchant)->with('success', $message);
    }
}
