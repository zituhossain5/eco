<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;

/** A reminder that was sent; the unique index keeps each one to a single time. */
class SubscriptionReminder extends Model
{
    public $timestamps = false;

    protected $connection = 'platform';

    protected $fillable = ['subscription_id', 'days_before', 'channel', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];
}
