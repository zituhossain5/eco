<?php

namespace Tests\Feature\Subscriptions;

use App\Http\Middleware\AdminMiddleware;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Payment;
use App\Services\FacebookCapiService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** The shop front of a locked store (prompt §4, §8 tests 7 and 12). */
class ShopLockTest extends TestCase
{
    use MakesSubscriptions, UsesTwoStores;

    /** What still answers while a store is locked. Everything else outside the dashboard is closed. */
    private const STAYS_OPEN = [
        'login', 'logout', 'admin',
        'admin/forgot-password', 'admin/reset-password', 'admin/reset-password/{token}', 'admin/invitation/{token}', 'admin/support/{token}', 'admin/support/leave',
        'api/pathao/webhook', 'api/redx/webhook', 'api/steadfast/webhook',
        'aamarpay/success', 'aamarpay/fail', 'aamarpay/cancel',
        'uddoktapay/verify', 'uddoktapay/ipn', 'uddoktapay/cancel', 'bkash/checkout-url/callback',
        'media/setting-images/{key}',
        'public/uploads/settings/{filename}', 'uploads/settings/{filename}', 'public/uploads/users/{filename}', 'uploads/users/{filename}',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->period($this->storeA, '2026-01-01', '2026-06-30');
        $this->dhaka('2026-07-01 00:00:00');
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_the_shop_works_until_midnight_and_the_other_store_keeps_working(): void
    {
        $this->dhaka('2026-06-30 23:59:59');
        $this->get('http://a.saas.test/customer/login')->assertOk();

        $this->dhaka('2026-07-01 00:00:00');
        $this->get('http://a.saas.test/customer/login')->assertStatus(503);
        $this->get('http://b.saas.test/customer/login')->assertOk();
    }

    public function test_every_shop_address_is_closed_except_the_listed_ones(): void
    {
        $wrong = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array(AdminMiddleware::class, Route::gatherRouteMiddleware($route), true)) {
                continue;
            }
            $open = in_array($route->uri(), self::STAYS_OPEN, true);
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                if ($open) {
                    $this->assertTrue(app(\App\Http\Middleware\LockStore::class)->staysOpen($route), $route->uri());

                    continue;
                }
                $status = $this->call($method, 'http://a.saas.test/'.ltrim(preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/'))->getStatusCode();
                if ($status !== 503) {
                    $wrong[] = "{$method} {$route->uri()}: {$status}";
                }
            }
        }

        $this->assertSame([], $wrong);
        $this->get('http://a.saas.test/no-such-page')->assertStatus(503);
    }

    public function test_the_page_is_neutral_and_not_cached(): void
    {
        $response = $this->get('http://a.saas.test/')->assertStatus(503)->assertSee('temporarily unavailable');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDoesNotMatchRegularExpression('/subscri|expire|payment|renew|suspend|fee\b|unpaid/i', $response->getContent());
        $this->getJson('http://a.saas.test/livesearch?keyword=tea')->assertStatus(503)->assertJson(['success' => false]);
    }

    public function test_scheduled_and_suspended_stores_are_closed_too(): void
    {
        $this->period($this->storeA, '2026-07-02', null);
        $this->get('http://a.saas.test/')->assertStatus(503);

        $this->period($this->storeA, '2026-01-01', null);
        $this->get('http://a.saas.test/customer/login')->assertOk();
        $this->storeA->update(['status' => 'suspended']);
        $this->get('http://a.saas.test/customer/login')->assertStatus(503);
    }

    public function test_the_store_login_page_opens(): void
    {
        $this->get('http://a.saas.test/login')->assertOk();
        $this->get('http://a.saas.test/admin/forgot-password')->assertOk();
    }

    public function test_a_courier_update_is_still_saved(): void
    {
        [$order] = $this->onStore('a', function () {
            OrderStatus::query()->firstOrCreate(['id' => 6], ['name' => 'Completed', 'slug' => 'completed', 'status' => 1]);

            DB::table('courierapis')->where('type', 'steadfast')->delete();
            DB::table('courierapis')->insert(['type' => 'steadfast', 'status' => 1, 'token' => 'lock-token']);

            return [$this->order(['consignment_id' => 'CN-77'])];
        });

        $this->postJson('http://a.saas.test/api/steadfast/webhook', [
            'notification_type' => 'delivery_status', 'consignment_id' => 'CN-77', 'invoice' => $order->invoice_id, 'status' => 'delivered',
        ], ['Authorization' => 'Bearer lock-token'])->assertOk();
        DB::connection('mysql')->table('courierapis')->where('type', 'steadfast')->delete(); // MyISAM: not undone by the test transaction

        $this->assertSame(6, (int) $this->onStore('a', fn () => Order::find($order->id)->order_status));
    }

    public function test_a_customer_payment_is_still_checked_and_saved(): void
    {
        $order = $this->onStore('a', function () {
            DB::table('payment_gateways')->where('type', 'aamarpay')->delete();
            \App\Models\PaymentGateway::forceCreate(['type' => 'aamarpay', 'status' => 1, 'app_key' => 'shop', 'app_secret' => 'sig', 'base_url' => 'https://sandbox.aamarpay.com/jsonpost.php']);
            $order = $this->order();
            Payment::forceCreate(['order_id' => $order->id, 'payment_method' => 'aamarpay', 'amount' => 400, 'payment_status' => 'pending']);

            return $order;
        });
        $transaction = "ORD{$order->id}_abc";
        $answer = ['pay_status' => 'Failed', 'mer_txnid' => $transaction, 'amount' => 400, 'pg_txnid' => 'PG1'];
        Http::fake(['sandbox.aamarpay.com/*' => Http::sequence()->push($answer)->push(['pay_status' => 'Successful'] + $answer)]);
        // Stops the controller before it queues its Facebook event for the end of the PHP process, where the test app is gone.
        Customer::addGlobalScope('no-facebook-event', fn () => throw new \Exception('no Facebook event in this test'));

        try {
            $this->post('http://a.saas.test/aamarpay/success', ['opt_a' => $order->id, 'mer_txnid' => $transaction])->assertRedirect();
            $this->assertSame('unpaid', $this->onStore('a', fn () => Order::find($order->id)->payment_status), 'still checked with aamarPay first');

            $this->post('http://a.saas.test/aamarpay/success', ['opt_a' => $order->id, 'mer_txnid' => $transaction])->assertRedirect();
        } finally {
            Customer::clearBootedModels();
        }

        $this->onStore('a', function () use ($order) {
            $this->assertSame('paid', Order::find($order->id)->payment_status);
            $this->assertSame('PG1', Payment::where('order_id', $order->id)->value('trx_id'));
        });
    }

    public function test_facebook_events_pause_while_locked(): void
    {
        $this->onStore('a', fn () => null);
        $service = new FacebookCapiService;
        foreach (['pixelId' => 'P1', 'accessToken' => 'T1', 'initialized' => true] as $property => $value) {
            if (property_exists($service, $property)) {
                (fn () => $this->{$property} = $value)->call($service);
            }
        }
        Http::fake();

        $this->assertFalse($service->sendEvent('Purchase', ['value' => 1], ['phone' => '01711000000']));
        Http::assertNothingSent();
    }

    public function test_nothing_is_locked_while_the_platform_is_off(): void
    {
        $this->storeA->update(['status' => 'suspended']);
        config(['platform.enabled' => false]);

        $this->get('http://a.saas.test/customer/login')->assertOk();
    }

    private function order(array $attributes = []): Order
    {
        return tap(Order::create([
            'invoice_id' => 'LOCK-'.Str::upper(Str::random(8)), 'amount' => 400, 'paid_amount' => 0, 'due_amount' => 400,
            'discount' => 0, 'shipping_charge' => 60, 'customer_id' => null, 'order_status' => 1, 'payment_status' => 'unpaid',
        ]), fn (Order $order) => $order->forceFill($attributes)->save());
    }
}
