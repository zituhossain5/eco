<?php

namespace App\Support;

class OrderTotals
{
    public const DELIVERY_CHARGE_RULES = ['integer', 'min:0', 'max:2147483647'];

    public static function grandTotal(float $subtotal, float $itemDiscount, float $orderDiscount, float $delivery, float $rewardDiscount = 0): float
    {
        return max(0, $subtotal - $itemDiscount - $orderDiscount - $rewardDiscount + $delivery);
    }
}
