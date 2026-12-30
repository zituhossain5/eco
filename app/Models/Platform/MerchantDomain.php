<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantDomain extends Model
{
    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    /** "ECO.localhost.:8080" → "eco.localhost": lowercase, no port, no trailing dot. */
    public static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host);

        return rtrim($host, '.');
    }

    public function setHostAttribute(string $value): void
    {
        $this->attributes['host'] = static::normalizeHost($value);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
