<?php

namespace App\Support;

use App\Models\Platform\Subscription;
use Illuminate\Support\Carbon;

/** How the system admin panel writes days, times and money. */
class PanelFormat
{
    public static function day(?string $day, string $empty = 'No end date'): string
    {
        return $day ? Carbon::parse($day)->format('j M Y') : $empty;
    }

    public static function time(?Carbon $time): string
    {
        return $time ? $time->copy()->setTimezone(config('platform.timezone'))->format('j M Y, g:i a') : '-';
    }

    public static function money(float|string|null $amount): string
    {
        return '৳ '.number_format((float) $amount, fmod((float) $amount, 1) == 0.0 ? 0 : 2);
    }

    public static function period(Subscription $period): string
    {
        return self::day($period->starts_on).' – '.($period->ends_on ? self::day($period->ends_on) : 'no end date');
    }
}
