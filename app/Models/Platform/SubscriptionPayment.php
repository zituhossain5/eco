<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money a store sent for its subscription. Written only by App\Subscriptions\PaymentDesk. */
class SubscriptionPayment extends Model
{
    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected $casts = ['amount' => 'decimal:2', 'decided_at' => 'datetime'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
