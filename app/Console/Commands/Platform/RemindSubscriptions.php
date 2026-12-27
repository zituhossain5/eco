<?php

namespace App\Console\Commands\Platform;

use App\Access\AccessControl;
use App\Mail\SubscriptionReminderMail;
use App\Models\Platform\Merchant;
use App\Models\Platform\Subscription;
use App\Models\Platform\SubscriptionReminder;
use App\Platform\MerchantContext;
use App\Subscriptions\StoreState;
use App\Subscriptions\StoreStatus;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Emails store owners 30, 15, 7, 3 and 1 days before their subscription ends
 * (config platform.subscription.reminder_days). Runs hourly, but each reminder goes out once:
 * its row is saved before sending and taken back when sending fails, so the next run tries
 * again. Days missed while the server was down give one mail, not several.
 *
 * It only sends mail. Stores lock by date (StoreStatus), whether or not this runs.
 */
class RemindSubscriptions extends Command
{
    protected $signature = 'subscriptions:remind';

    protected $description = 'Email store owners whose subscription ends soon';

    public function handle(MerchantContext $context, AccessControl $access): int
    {
        if (! config('platform.enabled')) {
            return self::SUCCESS;
        }

        $failed = false;
        foreach (Merchant::where('status', 'active')->orderBy('id')->get() as $merchant) {
            $reminder = null;
            try {
                $status = StoreStatus::of($merchant);
                $days = $this->dueReminder($status);
                if ($days === null) {
                    continue;
                }
                $reminder = SubscriptionReminder::createOrFirst(
                    ['subscription_id' => $status->period->id, 'days_before' => $days, 'channel' => 'email'], ['sent_at' => now()],
                );
                if (! $reminder->wasRecentlyCreated) {
                    $reminder = null;

                    continue;
                }

                $this->send($status, $this->ownerEmails($merchant, $context, $access));
                $this->line("{$merchant->slug}: reminded, {$status->daysLeft()} day(s) left");
            } catch (Throwable $e) {
                $failed = true;
                $reminder?->delete();
                report($e);
                $this->error("{$merchant->slug}: not reminded ({$e->getMessage()})");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The reminder this store should have had by now: the nearest one whose day has come. Days
     * before the period began (or before it was corrected) do not count.
     */
    private function dueReminder(StoreStatus $status): ?int
    {
        $left = $status->daysLeft();
        if ($status->state !== StoreState::Active || $left === null) {
            return null;
        }
        $days = collect(config('platform.subscription.reminder_days'))->filter(fn (int $days) => $days >= $left)->min();

        return $days !== null && StoreStatus::addDays($status->coveredUntil, -$days) >= $this->countsFrom($status->period) ? $days : null;
    }

    private function countsFrom(Subscription $period): string
    {
        $made = StoreStatus::today(CarbonImmutable::instance($period->created_at));

        // The period it replaced may already have sent today's reminder.
        return max($period->starts_on, $period->replaces_id ? StoreStatus::addDays($made, 1) : $made);
    }

    /** @return list<string> */
    private function ownerEmails(Merchant $merchant, MerchantContext $context, AccessControl $access): array
    {
        try {
            $context->activate($merchant);

            return $access->owners()->pluck('email')->filter()->unique()->values()->all()
                ?: throw new RuntimeException('the store has no active owner with an email address');
        } finally {
            $context->forget();
        }
    }

    /** @param list<string> $emails */
    private function send(StoreStatus $status, array $emails): void
    {
        // Without its own account, or with a log mailer on the live site, nobody would get the mail.
        $mailer = config('mail.mailers.platform');
        if (($mailer['transport'] === 'smtp' && blank($mailer['host'])) || (app()->isProduction() && in_array($mailer['transport'], ['log', 'array'], true))) {
            throw new RuntimeException('no mail account is set for the platform (PLATFORM_MAIL_* in .env)');
        }

        Mail::mailer('platform')->to($emails)->send(new SubscriptionReminderMail($status));
    }
}
