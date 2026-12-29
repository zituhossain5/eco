<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\OrderStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Phase 6: without a saved token anybody can send a "Steadfast" message, so Steadfast itself is asked. */
class SteadfastMessageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([6 => 'Completed', 11 => 'Cancelled'] as $id => $name) {
            OrderStatus::query()->firstOrCreate(['id' => $id], ['name' => $name, 'slug' => strtolower($name), 'status' => 1]);
        }
    }

    /** courierapis is a MyISAM table: the test transaction does not undo it. */
    protected function tearDown(): void
    {
        DB::table('courierapis')->where('type', 'steadfast')->delete();
        parent::tearDown();
    }

    public function test_a_made_up_message_does_not_deliver_or_cancel_an_order(): void
    {
        $this->steadfast(token: null);
        $order = $this->order();
        Http::fake(['*' => Http::response(['status' => 200, 'delivery_status' => 'in_review'])]);

        $this->message($order, 'delivered')->assertOk();
        $this->message($order, 'cancelled')->assertOk();

        $this->assertSame(5, (int) $order->fresh()->order_status);
    }

    public function test_a_real_message_still_works_without_a_token(): void
    {
        $this->steadfast(token: null);
        $order = $this->order();
        Http::fake(['*/status_by_cid/778899' => Http::response(['status' => 200, 'delivery_status' => 'delivered'])]);

        $this->message($order, 'delivered')->assertOk();

        $this->assertSame(6, (int) $order->fresh()->order_status);
    }

    public function test_a_message_changes_nothing_when_steadfast_cannot_be_asked(): void
    {
        $this->steadfast(token: null);
        $order = $this->order();
        Http::fake(['*' => Http::response('', 500)]);

        $this->message($order, 'delivered')->assertOk();

        $this->assertSame(5, (int) $order->fresh()->order_status);
    }

    public function test_an_unproved_message_cannot_attach_a_parcel_number_or_a_note(): void
    {
        $this->steadfast(token: null);
        $order = $this->order(['consignment_id' => null, 'courier_type' => null]);
        Http::fake(['*' => Http::response('', 404)]);

        $this->message($order, 'delivered', ['consignment_id' => '111'])->assertOk();
        $this->postJson('/api/steadfast/webhook', ['notification_type' => 'tracking_update', 'invoice' => $order->invoice_id, 'consignment_id' => '111', 'tracking_message' => 'Pay the rider twice'])->assertOk();

        $order->refresh();
        $this->assertNull($order->consignment_id);
        $this->assertStringNotContainsString('Pay the rider twice', (string) $order->admin_note.$order->note.$order->order_note.json_encode($order->getAttributes()));
        $this->assertSame(0, DB::table('courier_parcels')->where('consignment_id', '111')->count());
    }

    public function test_with_a_token_the_message_counts_and_a_wrong_token_is_refused(): void
    {
        $this->steadfast(token: 'secret-token');
        $order = $this->order();
        Http::fake();

        $this->message($order, 'delivered')->assertUnauthorized();
        $this->message($order, 'delivered', [], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
        $this->assertSame(5, (int) $order->fresh()->order_status);

        $this->message($order, 'delivered', [], ['Authorization' => 'Bearer secret-token'])->assertOk();
        $this->assertSame(6, (int) $order->fresh()->order_status);
        Http::assertNothingSent();
    }

    public function test_a_message_text_cannot_carry_html_into_the_order_note(): void
    {
        $this->steadfast(token: 'secret-token');
        $order = $this->order();

        $this->postJson('/api/steadfast/webhook', ['notification_type' => 'tracking_update', 'consignment_id' => '778899', 'tracking_message' => 'At hub <script>alert(1)</script><img src=x onerror=alert(1)>'], ['Authorization' => 'Bearer secret-token'])->assertOk();

        $note = (string) $order->fresh()->admin_note;
        $this->assertStringContainsString('At hub', $note);
        $this->assertStringNotContainsString('<', $note);
    }

    private function steadfast(?string $token): void
    {
        DB::table('courierapis')->where('type', 'steadfast')->delete();
        DB::table('courierapis')->insert(['type' => 'steadfast', 'status' => 1, 'api_key' => 'k', 'secret_key' => 's', 'url' => 'https://steadfast.test/api/v1', 'token' => $token]);
    }

    private function order(array $attributes = []): Order
    {
        return tap(Order::create([
            'invoice_id' => 'SF-'.Str::upper(Str::random(8)), 'amount' => 400, 'paid_amount' => 0, 'due_amount' => 400,
            'discount' => 0, 'shipping_charge' => 60, 'customer_id' => null, 'order_status' => 5, 'payment_status' => 'pending',
        ]), fn (Order $order) => $order->forceFill($attributes + ['consignment_id' => '778899', 'courier_type' => 'steadfast'])->save());
    }

    private function message(Order $order, string $status, array $more = [], array $headers = [])
    {
        return $this->postJson('/api/steadfast/webhook', $more + [
            'notification_type' => 'delivery_status', 'consignment_id' => $order->consignment_id, 'invoice' => $order->invoice_id, 'status' => $status,
        ], $headers);
    }
}
