<?php

namespace App\Access;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Customer phone numbers in the dashboard: staff without "customers.view_phone" see 017******78.
 * Pages outside the dashboard (nobody logged in as staff) are not affected.
 */
class CustomerPhone
{
    public static function visible(): bool
    {
        return Auth::guard('admin')->user()?->can('customers.view_phone') ?? true;
    }

    public static function show(?string $phone): ?string
    {
        return self::visible() ? $phone : self::mask($phone);
    }

    public static function mask(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }

        return strlen($phone) < 8
            ? str_repeat('*', strlen($phone))
            : substr($phone, 0, 3).str_repeat('*', strlen($phone) - 5).substr($phone, -2);
    }

    /**
     * Before validating a form that showed a hidden number: put the saved number back, so the
     * stars are never saved and staff cannot change a number they may not see.
     */
    public static function keepSaved(Request $request, string $field, ?string $saved): void
    {
        if (! self::visible() && filled($saved)) {
            $request->merge([$field => $saved]);
        }
    }
}
