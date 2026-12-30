<?php

namespace App\Support;

use App\Models\Order;
use App\Platform\WebhookSecret;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The customer's own link to an order. An order number can be guessed, so the page that shows
 * the name, phone and address also needs the key in the link, or the logged-in customer who
 * owns the order. The key is made from APP_KEY, the store and the order; nothing is stored.
 */
class OrderLink
{
    public static function url(Order $order): string
    {
        return route('customer.order_success', ['id' => $order->id, 'key' => self::key($order->id)]);
    }

    public static function key(int $orderId): string
    {
        return WebhookSecret::for('order-link|'.$orderId);
    }

    public static function opens(Request $request, Order $order): bool
    {
        $key = $request->query('key');
        if (is_string($key) && hash_equals(self::key($order->id), $key)) {
            return true;
        }

        $customer = Auth::guard('customer')->id();

        return $customer !== null && (int) $order->customer_id === (int) $customer;
    }
}
