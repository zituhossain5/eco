<?php

namespace Tests\Feature\Shop;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** An online payment counts for its own order, its full amount, once, and is never undone. */
class GatewayPaymentTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('payment_gateways')->whereIn('type', ['bkash', 'aamarpay', 'uddoktapay'])->delete();
        PaymentGateway::forceCreate(['type' => 'bkash', 'status' => 1, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p', 'base_url' => 'https://bkash.test']);
        PaymentGateway::forceCreate(['type' => 'aamarpay', 'status' => 1, 'app_key' => 'shop', 'app_secret' => 'sig', 'base_url' => 'https://sandbox.aamarpay.com/jsonpost.php']);
        $this->uddoktaPay('uddokta-key', 'https://uddokta.test/api/checkout-v2');
        // Stops the controllers before they queue a Facebook event for the end of the PHP process.
        Customer::addGlobalScope('no-facebook-event', fn () => throw new \Exception('no Facebook event in this test'));
    }

    protected function tearDown(): void
    {
        $this->uddoktaPay(null, null);
        Customer::clearBootedModels();
        // payment_gateways is a MyISAM table: the test transaction does not undo it.
        DB::table('payment_gateways')->whereIn('type', ['bkash', 'aamarpay', 'uddoktapay'])->delete();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ bKash

    public function test_bkash_payment_marks_its_own_order_paid(): void
    {
        $order = $this->order(400);
        $this->bkash(['merchantInvoiceNumber' => "Inv{$order->id}xABC", 'amount' => '400']);

        $this->get("/bkash/checkout-url/callback?status=success&paymentID=PID1&orderId={$order->id}")->assertRedirect();

        $this->assertPaid($order, 'TRX1', 400);
    }

    public function test_a_bkash_payment_for_a_small_order_cannot_pay_another_order(): void
    {
        $small = $this->order(20);
        $large = $this->order(5000);
        $this->bkash(['merchantInvoiceNumber' => "Inv{$small->id}xABC", 'amount' => '20']);

        $this->get("/bkash/checkout-url/callback?status=success&paymentID=PID1&orderId={$large->id}")->assertRedirect();

        $this->assertSame('pending', $large->fresh()->payment_status);
        $this->assertSame('paid', $small->fresh()->payment_status, 'the money counts for the order it was made for');
    }

    public function test_a_bkash_payment_without_a_known_order_pays_nothing(): void
    {
        $order = $this->order(400);
        $this->bkash(['merchantInvoiceNumber' => 'InvSOMETHING', 'amount' => '400']);

        $this->get("/bkash/checkout-url/callback?status=success&paymentID=PID1&orderId={$order->id}")->assertRedirect();

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_the_browser_that_started_the_bkash_payment_is_a_second_proof(): void
    {
        $order = $this->order(400);
        $this->bkash(['amount' => '400']); // an answer without the invoice number

        $this->withSession(['bkash_payments' => ['PID1' => $order->id]])
            ->get("/bkash/checkout-url/callback?status=success&paymentID=PID1&orderId={$order->id}")->assertRedirect();

        $this->assertPaid($order, 'TRX1', 400);
    }

    public function test_bkash_is_asked_for_the_status_when_the_first_answer_is_missing(): void
    {
        $order = $this->order(400);
        Http::fake([
            'bkash.test/tokenized/checkout/token/grant' => Http::response(['id_token' => 'T']),
            'bkash.test/tokenized/checkout/execute' => Http::response('', 500),
            'bkash.test/tokenized/checkout/payment/status' => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'trxID' => 'TRX2', 'amount' => '400', 'merchantInvoice' => "Inv{$order->id}xABC"]),
        ]);

        $this->get("/bkash/checkout-url/callback?status=success&paymentID=PID1&orderId={$order->id}")->assertRedirect();

        $this->assertPaid($order, 'TRX2', 400);
    }

    public function test_a_failed_bkash_payment_and_a_bad_call_change_nothing(): void
    {
        $order = $this->order(400);
        Http::fake([
            'bkash.test/tokenized/checkout/token/grant' => Http::response(['id_token' => 'T']),
            'bkash.test/*' => Http::response(['statusCode' => '2023', 'statusMessage' => 'Insufficient Balance']),
        ]);

        $this->get("/bkash/checkout-url/callback?status=success&paymentID=PID1&orderId={$order->id}")->assertRedirect();
        $this->get("/bkash/checkout-url/callback?status=cancel&orderId={$order->id}")->assertRedirect();
        $this->get('/bkash/checkout-url/callback')->assertRedirect();

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    // ----------------------------------------------------- the amount to pay

    public function test_the_amount_comes_from_the_order_not_from_the_session(): void
    {
        $order = $this->order(5000);
        Http::fake([
            'bkash.test/tokenized/checkout/token/grant' => Http::response(['id_token' => 'T']),
            'bkash.test/tokenized/checkout/create' => Http::response(['paymentID' => 'PID9', 'bkashURL' => 'https://pay.bkash.test/go']),
            'sandbox.aamarpay.com/*' => Http::response(['result' => 'true', 'payment_url' => 'https://pay.aamarpay.test/go']),
            'uddokta.test/*' => Http::response(['status' => true, 'message' => 'ok', 'payment_url' => 'https://pay.uddokta.test/go']),
        ]);
        $session = ['payable_amount' => 20];

        $this->withSession($session)->get("/bkash/checkout-url/create?order_id={$order->id}")->assertRedirect('https://pay.bkash.test/go');
        $this->withSession($session)->get("/aamarpay/checkout?order_id={$order->id}")->assertRedirect('https://pay.aamarpay.test/go');
        $this->withSession($session)->get("/uddoktapay/checkout?order_id={$order->id}")->assertRedirect('https://pay.uddokta.test/go');

        foreach (['tokenized/checkout/create', 'aamarpay.com', 'uddokta.test'] as $site) {
            Http::assertSent(fn (Request $request) => str_contains($request->url(), $site) && (float) $request['amount'] === 5000.0);
        }
        Http::assertSent(fn (Request $request) => str_starts_with((string) ($request['merchantInvoiceNumber'] ?? ''), "Inv{$order->id}x"));
    }

    public function test_paying_too_little_does_not_make_an_order_paid(): void
    {
        $order = $this->order(400);
        $this->bkash(['merchantInvoiceNumber' => "Inv{$order->id}xABC", 'amount' => '20']);

        $this->get("/bkash/checkout-url/callback?status=success&paymentID=PID1&orderId={$order->id}")->assertRedirect();

        $this->assertSame('pending', $order->fresh()->payment_status);
        $payment = Payment::where('order_id', $order->id)->first();
        $this->assertSame(['TRX1', 20.0, 'pending'], [$payment->trx_id, (float) $payment->amount, $payment->payment_status], 'the money received is still written down');
    }

    // ----------------------------------------------------- paid stays paid

    public function test_a_paid_order_stays_paid_whatever_is_opened_afterwards(): void
    {
        $order = $this->order(400, ['payment_status' => 'paid', 'payment_gateway' => 'aamarpay', 'order_status' => 5]);
        Http::fake([
            'sandbox.aamarpay.com/*' => Http::response(['pay_status' => 'Successful', 'mer_txnid' => "ORD{$order->id}_abc", 'amount' => 400, 'pg_txnid' => 'PG1', 'result' => 'true', 'payment_url' => 'https://pay.aamarpay.test/go']),
            'uddokta.test/*' => Http::response(['status' => 'PENDING', 'metadata' => ['order_id' => $order->id], 'payment_url' => 'https://pay.uddokta.test/go']),
            'bkash.test/*' => Http::response(['id_token' => 'T', 'paymentID' => 'P', 'bkashURL' => 'https://pay.bkash.test/go']),
        ]);

        $this->get("/aamarpay/checkout?order_id={$order->id}");
        $this->get("/uddoktapay/checkout?order_id={$order->id}");
        $this->get("/bkash/checkout-url/create?order_id={$order->id}");
        $this->post('/aamarpay/success', ['opt_a' => $order->id, 'mer_txnid' => "ORD{$order->id}_abc"]);
        $this->post('/aamarpay/fail', ['opt_a' => $order->id]);
        $this->withSession(['aamarpay_order_id' => $order->id])->get('/aamarpay/cancel');
        $this->get('/uddoktapay/verify?invoice_id=INV1');

        $order->refresh();
        $this->assertSame(['paid', 5, 'aamarpay'], [$order->payment_status, (int) $order->order_status, $order->payment_gateway]);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'checkout-v2') || str_contains($request->url(), 'jsonpost') || str_contains($request->url(), 'checkout/create'));
    }

    // ------------------------------------------------------------- UddoktaPay

    public function test_uddoktapay_message_marks_the_order_paid(): void
    {
        $order = $this->order(400);
        Http::fake(['uddokta.test/*' => Http::response(['status' => 'COMPLETED', 'amount' => '400.00', 'transaction_id' => 'UTRX', 'metadata' => ['order_id' => $order->id]])]);

        $this->postJson('/uddoktapay/ipn', ['invoice_id' => 'INV1', 'status' => 'COMPLETED'], ['RT-UDDOKTAPAY-API-KEY' => 'uddokta-key'])->assertOk();

        $this->assertPaid($order, 'UTRX', 400);
    }

    public function test_uddoktapay_message_with_a_wrong_key_is_refused(): void
    {
        $order = $this->order(400);
        Http::fake(['uddokta.test/*' => Http::response(['status' => 'COMPLETED', 'amount' => '400', 'metadata' => ['order_id' => $order->id]])]);

        $this->postJson('/uddoktapay/ipn', ['invoice_id' => 'INV1', 'status' => 'COMPLETED'])->assertForbidden();
        $this->postJson('/uddoktapay/ipn', ['invoice_id' => 'INV1', 'status' => 'COMPLETED'], ['RT-UDDOKTAPAY-API-KEY' => 'guess'])->assertForbidden();

        $this->assertSame('pending', $order->fresh()->payment_status);
        Http::assertNothingSent();
    }

    public function test_payment_addresses_of_a_gateway_that_is_not_set_up_do_not_crash(): void
    {
        DB::table('payment_gateways')->whereIn('type', ['bkash', 'aamarpay', 'uddoktapay'])->delete();
        $this->uddoktaPay(null, null);
        Http::fake();
        $order = $this->order(400);

        foreach (["/uddoktapay/checkout?order_id={$order->id}", '/uddoktapay/verify?invoice_id=1', "/aamarpay/checkout?order_id={$order->id}", "/bkash/checkout-url/create?order_id={$order->id}", "/bkash/checkout-url/callback?paymentID=1&orderId={$order->id}"] as $url) {
            $this->get($url)->assertRedirect();
        }
        $this->postJson('/uddoktapay/ipn', ['invoice_id' => '1'])->assertForbidden();
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- helpers

    /** The live site reads the UddoktaPay key from .env. */
    private function uddoktaPay(?string $key, ?string $url): void
    {
        foreach (['UDDOKTAPAY_API_KEY' => $key, 'UDDOKTAPAY_API_URL' => $url] as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = (string) $value;
        }
    }

    private function bkash(array $answer): void
    {
        Http::fake([
            'bkash.test/tokenized/checkout/token/grant' => Http::response(['id_token' => 'T']),
            'bkash.test/*' => Http::response($answer + ['statusCode' => '0000', 'transactionStatus' => 'Completed', 'trxID' => 'TRX1']),
        ]);
    }

    private function order(float $amount, array $attributes = []): Order
    {
        $order = tap(Order::create([
            'invoice_id' => 'PAY-'.Str::upper(Str::random(8)), 'amount' => $amount, 'paid_amount' => 0, 'due_amount' => $amount,
            'discount' => 0, 'shipping_charge' => 0, 'customer_id' => null, 'order_status' => 1, 'payment_status' => 'pending',
        ]), fn (Order $order) => $order->forceFill($attributes)->save());
        Payment::forceCreate(['order_id' => $order->id, 'payment_method' => 'bkash', 'amount' => 0, 'payment_status' => 'pending']);

        return $order;
    }

    private function assertPaid(Order $order, string $trxId, float $amount): void
    {
        $this->assertSame('paid', $order->fresh()->payment_status);
        $payment = Payment::where('order_id', $order->id)->first();
        $this->assertSame(['paid', $trxId, $amount], [$payment->payment_status, $payment->trx_id, (float) $payment->amount]);
    }
}
