<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Platform\SubscriptionPayment;
use App\Platform\PlatformSettings;
use App\Subscriptions\CurrentStore;
use App\Subscriptions\PaymentDesk;
use App\Subscriptions\PlanLimits;
use App\Subscriptions\SubscriptionProblem;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Toastr;

/**
 * My Subscription, for the store owner (PermissionCatalog::STORE_OWNER). Sending a payment only
 * records it: the system admin approves it, and that extends the store.
 */
class SubscriptionController extends Controller
{
    private const MAX_WAITING = 5;

    public function __construct(private readonly CurrentStore $store)
    {
    }

    public function show(PlanLimits $limits)
    {
        $status = $this->store->status();
        $period = $status->period;

        return view('backEnd.subscription.show', [
            'status' => $status,
            'plan' => $period?->plan,
            'usage' => $limits->usage(),
            'price' => $period?->plan?->price ?? $period?->price,
            'canPay' => $this->canPay(),
            'methods' => config('platform.subscription.methods'),
            'payTo' => PlatformSettings::payTo(),
            'support' => PlatformSettings::support(),
            'payments' => SubscriptionPayment::where('merchant_id', $status->merchant->getKey())->with('subscription')->latest('id')->limit(50)->get(),
        ]);
    }

    public function pay(Request $request, PaymentDesk $desk)
    {
        $input = $request->validate([
            'method' => ['required', Rule::in(array_keys(config('platform.subscription.methods')))],
            'amount' => 'required|numeric|gt:0|max:99999999',
            'transaction_id' => 'nullable|required_unless:method,cash|string|max:100',
        ], ['transaction_id.required_unless' => 'Write the transaction ID from your payment message.']);

        $merchant = $this->store->status()->merchant;
        if (! $this->canPay()) {
            throw ValidationException::withMessages(['amount' => 'Your store has no end date, so there is nothing to pay.']);
        }
        if (SubscriptionPayment::where('merchant_id', $merchant->getKey())->where('status', 'pending')->count() >= self::MAX_WAITING) {
            throw ValidationException::withMessages(['transaction_id' => 'You already have '.self::MAX_WAITING.' payments waiting for approval. Please contact support.']);
        }

        try {
            $desk->submit($merchant, $input['method'], $input['amount'], $input['transaction_id'] ?? null, $request->user('admin')->email);
        } catch (SubscriptionProblem $problem) {
            throw ValidationException::withMessages(['transaction_id' => $problem->getMessage()]);
        }
        Toastr::success('We check it and then extend your store.', 'Payment sent');

        return redirect()->route('admin.subscription.show');
    }

    private function canPay(): bool
    {
        $status = $this->store->status();

        return $status->period === null || $status->coveredUntil !== null;
    }
}
