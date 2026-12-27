<?php

namespace Tests\Feature\Subscriptions;

use App\Mail\SubscriptionReminderMail;
use App\Models\Platform\SubscriptionReminder;
use App\Subscriptions\PaymentDesk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** Emails before the end date, each one once (prompt §4 "Send reminders"). */
class RemindersTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesTwoStores;

    private string $ownerEmail;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        Mail::fake();
        config(['mail.mailers.platform.transport' => 'smtp', 'mail.mailers.platform.host' => 'mail.platform.test']);
        $this->ownerEmail = $this->onStore('a', function () {
            $this->staffWith('orders.view');
            $this->account(['status' => 0])->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Admin', 'admin'));

            return $this->owner()->email;
        });
        $this->app->make(\App\Platform\MerchantContext::class)->forget();
        // Store B has no end date, so it never gets one.
        $this->period($this->storeA, '2026-01-01', '2026-12-31')->newQuery()
            ->where('merchant_id', $this->storeA->id)->update(['created_at' => '2026-01-01 00:00:00']);
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_one_mail_on_each_reminder_day_to_active_owners_only(): void
    {
        $sentOn = [];
        for ($left = 32; $left >= -2; $left--) {
            $this->dhaka('2026-12-31 09:30');
            $this->travel(-$left)->days();
            $before = Mail::sent(SubscriptionReminderMail::class)->count();
            $this->remind();
            $this->remind();
            if (($new = Mail::sent(SubscriptionReminderMail::class)->count() - $before) > 0) {
                $sentOn[$left] = $new;
            }
        }

        $this->assertSame([30 => 1, 15 => 1, 7 => 1, 3 => 1, 1 => 1], $sentOn);
        Mail::assertSent(SubscriptionReminderMail::class, fn ($mail) => $mail->hasTo($this->ownerEmail) && count($mail->to) === 1 && $mail->mailer === 'platform');
        $this->assertSame('mysql', DB::getDefaultConnection());
    }

    public function test_a_missed_day_is_caught_up_with_one_mail(): void
    {
        $this->dhaka('2026-12-26 09:30'); // 5 days left; 30, 15 and 7 were missed
        $this->remind();
        Mail::assertSent(SubscriptionReminderMail::class, 1);
        Mail::assertSent(SubscriptionReminderMail::class, fn ($mail) => str_contains($mail->render(), '5 days'));

        $this->dhaka('2026-12-27 09:30');
        $this->remind();
        Mail::assertSent(SubscriptionReminderMail::class, 1);
    }

    public function test_a_short_new_period_does_not_start_with_an_old_reminder(): void
    {
        $this->dhaka('2026-12-01 08:00');
        $this->period($this->storeA, '2026-12-01', '2026-12-15');
        $this->remind();
        Mail::assertNothingSent();

        $this->dhaka('2026-12-08 09:00');
        $this->remind();
        Mail::assertSent(SubscriptionReminderMail::class, 1);
    }

    public function test_no_mail_after_renewal_or_while_suspended(): void
    {
        $this->dhaka('2026-12-24 09:00');
        $this->storeA->update(['status' => 'suspended']);
        $this->remind();
        $this->storeA->update(['status' => 'active']);
        $this->app->make(PaymentDesk::class)->record($this->storeA, 'cash', 100, null);
        $this->remind();

        Mail::assertNothingSent();
    }

    public function test_a_failed_mail_is_tried_again(): void
    {
        $this->dhaka('2026-12-24 09:00');
        $fake = Mail::getFacadeRoot();
        Mail::shouldReceive('forgetMailers');
        Mail::shouldReceive('mailer')->andReturnSelf();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('mail server down'));
        $this->artisan('subscriptions:remind')->assertFailed();
        $this->assertSame(0, SubscriptionReminder::count());

        Mail::swap($fake);
        $this->remind();
        $this->assertSame(1, $fake->sent(SubscriptionReminderMail::class)->count());
        $this->assertSame([7], SubscriptionReminder::pluck('days_before')->all());
    }

    /** Never through the .env MAIL_* account: that one belongs to a store. */
    public function test_without_a_platform_mail_account_nothing_is_sent_or_marked(): void
    {
        $this->dhaka('2026-12-24 09:00');
        config(['mail.mailers.platform.host' => null]);
        $this->artisan('subscriptions:remind')->expectsOutputToContain('PLATFORM_MAIL_')->assertFailed();

        Mail::assertNothingSent();
        $this->assertSame(0, SubscriptionReminder::count());
        $this->assertStringNotContainsString("env('MAIL_", str(file_get_contents(config_path('mail.php')))->after("'platform' => [")->before("'failover'"));
    }

    public function test_the_mail_names_the_store_the_date_and_the_page(): void
    {
        $this->dhaka('2026-12-30 09:00');
        $this->remind();

        Mail::assertSent(SubscriptionReminderMail::class, function ($mail) {
            $mail->assertHasSubject('Store A: your subscription ends on 31 Dec 2026');
            $html = $mail->render();

            return str_contains($html, '1 day') && str_contains($html, 'https://a.saas.test/admin/subscription');
        });
    }

    private function remind(): void
    {
        $this->artisan('subscriptions:remind')->assertSuccessful();
    }
}
