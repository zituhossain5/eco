<?php

namespace App\Services;

use App\Models\GeneralSetting;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Payment;
use App\Models\SmsGateway;
use App\Support\SteadfastWebhookStatus;
use Illuminate\Support\Facades\Log;

/**
 * কুরিয়ার ওয়েবহুক থেকে অর্ডার স্ট্যাটাস আপডেট — RedX / Steadfast ইত্যাদি।
 */
class CourierWebhookOrderService
{
    public function applyStatusChange(Order $order, int $newOrderStatus, string $sourceLabel = 'Courier'): bool
    {
        $oldStatus = (int) $order->order_status;
        $newOrderStatus = (int) $newOrderStatus;

        if ($oldStatus === $newOrderStatus) {
            return false;
        }

        $order->order_status = $newOrderStatus;

        if (SteadfastWebhookStatus::isCompleted($newOrderStatus)) {
            $order->payment_status = 'paid';
        } elseif (SteadfastWebhookStatus::isCancelled($newOrderStatus)) {
            $order->payment_status = 'cancelled';
        }

        $order->save();

        $this->syncPaymentRecordStatus($order, $newOrderStatus);

        // Stock is handled centrally: the Order::updated hook routes every status
        // change through InventoryService (idempotent), so no manual stock math here.

        if (SteadfastWebhookStatus::isCompleted($newOrderStatus) && $oldStatus !== $newOrderStatus) {
            if (($order->order_purpose ?: 'sale') === \App\Support\OrderPurpose::SALE) {
                \App\Helpers\FundHelper::creditSale(
                    $order,
                    "Order complete via {$sourceLabel} webhook (#{$order->invoice_id})",
                    1
                );
            }
        }

        $this->sendStatusUpdateSMS($order, $newOrderStatus, $sourceLabel);

        return true;
    }

    private function syncPaymentRecordStatus(Order $order, int $orderStatusId): void
    {
        $payment = Payment::where('order_id', $order->id)->orderByDesc('id')->first();
        if (! $payment) {
            return;
        }

        if (SteadfastWebhookStatus::isCompleted($orderStatusId)) {
            $payment->payment_status = 'paid';
            if ((float) $payment->amount <= 0) {
                $payment->amount = (float) $order->amount;
            }
        } elseif (SteadfastWebhookStatus::isCancelled($orderStatusId)) {
            $payment->payment_status = 'cancelled';
        } else {
            return;
        }

        $payment->save();
    }

    public function appendCourierNote(Order $order, string $message, string $prefix = 'Steadfast'): void
    {
        $line = '['.$prefix.' '.now()->format('Y-m-d H:i').'] '.trim(strip_tags($message)); // shown as HTML with the staff's own note
        $existing = trim((string) ($order->admin_note ?? ''));
        $order->admin_note = $existing !== '' ? $existing."\n".$line : $line;
        $order->save();
    }

    private function sendStatusUpdateSMS(Order $order, int $newStatus, string $sourceLabel): void
    {
        try {
            $sms_gateway = SmsGateway::where('status', 1)->first();
            $site_setting = GeneralSetting::first();
            $orderStatus = OrderStatus::find($newStatus);

            if (! $sms_gateway || ! $order->customer || ! $orderStatus) {
                return;
            }

            $data = [
                'api_key' => $sms_gateway->api_key,
                'number' => $order->customer->phone,
                'type' => 'text',
                'senderid' => $sms_gateway->serderid,
                'message' => "Dear {$order->customer->name},\r\n"
                    ."Your order (Order ID: {$order->invoice_id}) status: {$orderStatus->name} via {$sourceLabel}.\r\n"
                    ."Thank you — {$site_setting->name}!",
            ];

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $sms_gateway->url);
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_exec($ch);
            curl_close($ch);
        } catch (\Throwable $e) {
            Log::error("{$sourceLabel} webhook SMS failed", ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }
}
