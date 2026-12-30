<?php

namespace App\Subscriptions;

use App\Models\Platform\Merchant;
use App\Models\Platform\Plan;
use App\Models\Platform\PlatformUser;
use App\Models\Platform\SubscriptionPayment;
use App\Platform\Activity;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Records what stores paid for their subscription. Sending a payment changes nothing else;
 * only approve() asks SubscriptionManager for the next period, once per payment.
 */
class PaymentDesk
{
    public function __construct(private readonly SubscriptionManager $subscriptions, private readonly Activity $activity)
    {
    }

    /** @param ?string $by email of the store account that sent it; null when the system admin records it */
    public function submit(Merchant $merchant, string $method, float|string $amount, ?string $transactionId, ?string $by): SubscriptionPayment
    {
        if (! array_key_exists($method, config('platform.subscription.methods'))) {
            throw new SubscriptionProblem('Choose one of the payment methods.');
        }
        if (! is_numeric($amount) || $amount <= 0 || $amount > 99999999) {
            throw new SubscriptionProblem('The amount must be more than 0.');
        }
        $transactionId = $this->cleanId($transactionId);
        if ($transactionId === null && $method !== 'cash') {
            throw new SubscriptionProblem('The transaction ID is needed for this payment method.');
        }

        try {
            return DB::connection('platform')->transaction(function () use ($merchant, $method, $amount, $transactionId, $by) {
                $payment = SubscriptionPayment::create([
                    'merchant_id' => $merchant->getKey(), 'method' => $method, 'amount' => $amount,
                    'transaction_id' => $transactionId, 'submitted_by' => $by,
                ]);
                $this->log('payment.sent', $payment);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            // Rejected, for example for a wrong amount: the same store may send it again.
            $payment = SubscriptionPayment::where(['method' => $method, 'transaction_id' => $transactionId])->first();
            if ($payment?->merchant_id === $merchant->getKey() && $payment->status === 'rejected') {
                return $this->sendAgain($payment, $amount, $by);
            }
            throw new SubscriptionProblem('This transaction ID has already been used with this payment method.');
        }
    }

    private function sendAgain(SubscriptionPayment $payment, float|string $amount, ?string $by): SubscriptionPayment
    {
        return $this->locked($payment, function (SubscriptionPayment $payment) use ($amount, $by) {
            if ($payment->status === 'rejected') {
                $payment->update([
                    'status' => 'pending', 'amount' => $amount, 'submitted_by' => $by,
                    'decided_by' => null, 'decided_at' => null, 'decision_note' => null,
                ]);
                $this->log('payment.sent', $payment);
            }
        });
    }

    /** Extends the store once. Approving the same payment again returns it unchanged. */
    public function approve(
        SubscriptionPayment $payment, ?PlatformUser $by = null, ?string $note = null,
        ?string $startsOn = null, Length|string|null $length = null, ?Plan $plan = null,
    ): SubscriptionPayment {
        return $this->locked($payment, function (SubscriptionPayment $payment) use ($by, $note, $startsOn, $length, $plan) {
            if ($payment->status === 'approved') {
                return;
            }
            $period = $this->subscriptions->renew($payment->merchant, $plan, $startsOn, $length, $payment->amount, $note, $by);
            $payment->update([
                'status' => 'approved', 'decided_by' => $by?->getKey(), 'decided_at' => now(),
                'decision_note' => $note, 'subscription_id' => $period->getKey(),
            ]);
            $this->log('payment.approved', $payment, ['until' => $period->ends_on ?? 'no end date', 'note' => $note]);
        });
    }

    public function reject(SubscriptionPayment $payment, string $note, ?PlatformUser $by = null): SubscriptionPayment
    {
        if (trim($note) === '') {
            throw new SubscriptionProblem('Write why the payment is rejected; the store owner sees it.');
        }

        return $this->locked($payment, function (SubscriptionPayment $payment) use ($note, $by) {
            if ($payment->status === 'approved') {
                throw new SubscriptionProblem('This payment is already approved. Change the subscription dates instead.');
            }
            $payment->update([
                'status' => 'rejected', 'decided_by' => $by?->getKey(), 'decided_at' => now(),
                'decision_note' => mb_substr(trim($note), 0, 500),
            ]);
            $this->log('payment.rejected', $payment, ['note' => $payment->decision_note]);
        });
    }

    /** A payment the system admin received directly: saved and approved together, or not at all. */
    public function record(
        Merchant $merchant, string $method, float|string $amount, ?string $transactionId, ?PlatformUser $by = null, ?string $note = null,
        ?string $startsOn = null, Length|string|null $length = null, ?Plan $plan = null,
    ): SubscriptionPayment {
        return DB::connection('platform')->transaction(function () use ($merchant, $method, $amount, $transactionId, $by, $note, $startsOn, $length, $plan) {
            SubscriptionManager::lock($merchant->getKey());

            return $this->approve($this->submit($merchant, $method, $amount, $transactionId, null), $by, $note, $startsOn, $length, $plan);
        });
    }

    private function log(string $action, SubscriptionPayment $payment, array $more = []): void
    {
        $this->activity->record($action, $payment->merchant, "#{$payment->id}", new: array_filter([
            'method' => $payment->method, 'amount' => (string) $payment->amount, 'transaction_id' => $payment->transaction_id,
        ] + $more, fn ($value) => $value !== null));
    }

    /** Works on a fresh, locked copy of the row, so a second click waits and then sees the first one's result. */
    private function locked(SubscriptionPayment $payment, Closure $change): SubscriptionPayment
    {
        return DB::connection('platform')->transaction(function () use ($payment, $change) {
            SubscriptionManager::lock($payment->merchant_id);
            $fresh = SubscriptionPayment::whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $change($fresh);

            return $fresh;
        });
    }

    /** "ab 12c" and "AB12C" are the same transaction. */
    private function cleanId(?string $id): ?string
    {
        $id = mb_strtoupper(preg_replace('/\s+/u', '', (string) $id));

        if (mb_strlen($id) > 100) {
            throw new SubscriptionProblem('The transaction ID is too long.');
        }

        return $id === '' ? null : $id;
    }
}
