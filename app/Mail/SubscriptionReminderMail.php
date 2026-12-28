<?php

namespace App\Mail;

use App\Platform\PlatformSettings;
use App\Subscriptions\StoreStatus;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;

/** Tells a store owner that the subscription ends soon (subscriptions:remind). */
class SubscriptionReminderMail extends Mailable
{
    public function __construct(private readonly StoreStatus $status)
    {
    }

    public function build()
    {
        $merchant = $this->status->merchant;
        $endsOn = Carbon::parse($this->status->coveredUntil)->format('j M Y');
        $lastOpenDay = $this->status->lastOpenDay();

        return $this->subject("{$merchant->name}: your subscription ends on {$endsOn}")
            ->view('emails.subscription_reminder')
            ->with([
                'storeName' => $merchant->name,
                'endsOn' => $endsOn,
                'daysLeft' => $this->status->daysLeft(),
                'lastOpenDay' => $lastOpenDay !== $this->status->coveredUntil ? Carbon::parse($lastOpenDay)->format('j M Y') : null,
                'viewOnly' => $merchant->expired_access === 'view_only',
                'link' => 'https://'.$merchant->primaryHost().route('admin.subscription.show', [], false),
                'support' => PlatformSettings::support(),
            ]);
    }
}
