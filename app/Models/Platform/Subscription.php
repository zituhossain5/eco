<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * One period of a store. Dates are plain "YYYY-MM-DD" days in Asia/Dhaka and stay strings,
 * so no time zone can move them. Written only by App\Subscriptions\SubscriptionManager; a
 * saved row never changes, a correction is a new row that points at it with replaces_id.
 */
class Subscription extends Model
{
    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $attributes = ['grace_days' => 0, 'price' => 0, 'kind' => 'manual'];

    protected $casts = ['grace_days' => 'integer', 'price' => 'decimal:2'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A subscription period is never changed; add a replacement.'));
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function replacedBy(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_id');
    }

    /** Without the rows a correction replaced. */
    public function scopeInForce(Builder $query): void
    {
        $query->whereDoesntHave('replacedBy');
    }
}
