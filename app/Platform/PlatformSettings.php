<?php

namespace App\Platform;

use App\Models\Platform\PlatformSetting;
use Illuminate\Support\Facades\DB;

/**
 * Where stores pay and how they reach support. Set on the panel's Settings page; a field that
 * was never saved there falls back to .env (config/platform.php). Saved empty means "not shown".
 */
class PlatformSettings
{
    public const FIELDS = [
        'pay_to.bkash' => 'bKash number', 'pay_to.nagad' => 'Nagad number', 'pay_to.bank' => 'Bank account',
        'support.phone' => 'Support phone', 'support.email' => 'Support email',
    ];

    public function __construct(private readonly Activity $activity)
    {
    }

    /** @return array<string, ?string> every field, e.g. "pay_to.bkash" */
    public static function all(): array
    {
        $saved = PlatformSetting::whereIn('key', array_keys(self::FIELDS))->pluck('value', 'key');

        return collect(self::FIELDS)->map(fn ($label, $key) => $saved->has($key) ? $saved[$key] : config("platform.subscription.{$key}"))->all();
    }

    /** @return array<string, string> filled ones only: method => account */
    public static function payTo(): array
    {
        return self::group('pay_to');
    }

    /** @return array<string, string> filled ones only: phone, email */
    public static function support(): array
    {
        return self::group('support');
    }

    /** @param array<string, ?string> $values */
    public function save(array $values): void
    {
        DB::connection('platform')->transaction(function () use ($values) {
            $old = self::all();
            $new = array_filter(array_intersect_key($values, self::FIELDS), fn ($value, $key) => (string) $value !== (string) $old[$key], ARRAY_FILTER_USE_BOTH);
            foreach ($new as $key => $value) {
                PlatformSetting::updateOrCreate(['key' => $key], ['value' => $value]);
            }
            if ($new) {
                $this->activity->record('settings.updated', null, null, array_intersect_key($old, $new), $new);
            }
        });
    }

    private static function group(string $group): array
    {
        $values = [];
        foreach (self::all() as $key => $value) {
            if (str_starts_with($key, "{$group}.") && filled($value)) {
                $values[substr($key, strlen($group) + 1)] = $value;
            }
        }

        return $values;
    }
}
