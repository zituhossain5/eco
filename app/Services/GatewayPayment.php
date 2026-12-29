<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * What an online payment (bKash, aamarPay, UddoktaPay) may do to an order. The controllers call
 * this only with an answer from the gateway's own server. A payment counts once, only for the
 * full amount, and a paid order is never set back by an old link or a late "failed" message.
 */
class GatewayPayment
{
    /** The whole amount of the order; never a number from the browser or its session. */
    public static function amountToPay(Order $order): float
    {
        return round((float) ($order->customer_payable_amount ?: $order->amount), 2);
    }

    public static function isPaid(Order $order): bool
    {
        return strtolower((string) $order->payment_status) === 'paid';
    }

    /** The customer is sent to the gateway. */
    public static function started(Order $order, string $gateway): void
    {
        self::change($order, ['payment_gateway' => $gateway, 'payment_status' => 'pending']);
    }

    /** The gateway did not take the money. */
    public static function failed(Order $order, string $gateway, string $status = 'failed'): void
    {
        if ($order->payment_gateway === $gateway) {
            self::change($order, ['payment_status' => $status]);
        }
    }

    /** The gateway took $amount. True when this made the order paid. */
    public static function received(Order $order, string $gateway, float $amount, ?string $trxId, ?string $sender = null): bool
    {
        return DB::transaction(function () use ($order, $gateway, $amount, $trxId, $sender) {
            if (! self::lock($order) || self::isPaid($order)) {
                return false;
            }

            $enough = $amount + 0.01 >= self::amountToPay($order);
            $status = $enough ? 'paid' : 'pending';
            if (! $enough) {
                Log::warning('Online payment is less than the order amount; the order stays unpaid', [
                    'order_id' => $order->id, 'gateway' => $gateway, 'received' => $amount, 'needed' => self::amountToPay($order), 'trx_id' => $trxId,
                ]);
            }

            $payment = Payment::where('order_id', $order->id)->first();
            if ($payment) {
                $payment->payment_status = $status;
                $payment->amount = $amount;
                $payment->trx_id = $trxId ?: $payment->trx_id;
                $payment->sender_number = $sender ?: $payment->sender_number;
                $payment->save();
            }

            $order->payment_gateway = $gateway;
            $order->payment_status = $status;
            $order->save();

            return $enough;
        });
    }

    /** Reads the order again and holds its row, so two messages at the same moment count once. */
    private static function lock(Order $order): bool
    {
        $row = Order::whereKey($order->id)->lockForUpdate()->first();
        if ($row) {
            $order->setRawAttributes($row->getAttributes(), true);
        }

        return $row !== null;
    }

    private static function change(Order $order, array $values): void
    {
        DB::transaction(function () use ($order, $values) {
            if (self::lock($order) && ! self::isPaid($order)) {
                $order->forceFill($values)->save();
            }
        });
    }
}
