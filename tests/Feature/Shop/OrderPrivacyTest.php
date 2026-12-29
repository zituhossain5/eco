<?php

namespace Tests\Feature\Shop;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\GeneralSetting;
use App\Models\Order;
use App\Models\Shipping;
use App\Support\OrderLink;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A customer's name, phone and address are only shown to that customer. */
class OrderPrivacyTest extends TestCase
{
    use DatabaseTransactions;

    private const PRIVATE = ['Rahima Private', '01712345678', '77 Hidden Lane'];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralSetting::forceCreate(['name' => 'Shop', 'white_logo' => '', 'dark_logo' => '', 'favicon' => '', 'status' => 1]);
        Contact::forceCreate(['id' => 990001, 'phone' => '', 'email' => '', 'address' => '', 'status' => 1]);
        Cache::flush();
    }

    public function test_a_stranger_cannot_open_an_order_by_its_number(): void
    {
        $order = $this->order();

        $this->get("/customer/order-success/{$order->id}")->assertRedirect(route('customer.order_track'));
        $this->get("/customer/order-success/{$order->id}?key=".str_repeat('a', 40))->assertRedirect(route('customer.order_track'));
        $this->get("/customer/order-success/{$order->id}?key[]=x")->assertRedirect(route('customer.order_track'));
        $this->get('/customer/order-success/999999999')->assertRedirect(route('customer.order_track'));
    }

    public function test_the_link_of_one_order_does_not_open_another(): void
    {
        [$mine, $other] = [$this->order(), $this->order()];

        $this->get(OrderLink::url($mine))->assertOk()->assertSee('Rahima Private');
        $this->get(str_replace("/{$mine->id}?", "/{$other->id}?", OrderLink::url($mine)))->assertRedirect(route('customer.order_track'));
    }

    public function test_the_customer_who_owns_the_order_opens_it_without_a_key(): void
    {
        $owner = $this->customer('01712345678');
        $stranger = $this->customer('01799999999');
        $order = $this->order(['customer_id' => $owner->id]);

        $this->actingAs($owner, 'customer')->get("/customer/order-success/{$order->id}")->assertOk()->assertSee('77 Hidden Lane');
        $this->actingAs($stranger, 'customer')->get("/customer/order-success/{$order->id}")->assertRedirect(route('customer.order_track'));
    }

    public function test_tracking_shows_personal_details_only_when_number_and_phone_match(): void
    {
        $order = $this->order();
        $page = fn (array $input) => $this->get(route('customer.order_track_result').'?'.http_build_query($input))->assertOk()->assertSee($order->invoice_id);

        $page(['invoice_id' => $order->invoice_id])->assertDontSee(self::PRIVATE[0])->assertDontSee(self::PRIVATE[1])->assertDontSee(self::PRIVATE[2]);
        $page(['phone' => '01712345678'])->assertDontSee(self::PRIVATE[0])->assertDontSee(self::PRIVATE[2]);
        $page(['invoice_id' => $order->invoice_id, 'phone' => '01712345678'])->assertSee(self::PRIVATE[0])->assertSee(self::PRIVATE[2]);
    }

    public function test_the_mobile_app_tracking_address_shows_personal_details_only_with_the_phone(): void
    {
        $order = $this->order();
        $url = '/api/v1/mobile/orders/track/'.$order->invoice_id;

        foreach (['', '?phone=01799999999', '?phone[]=01712345678'] as $guess) {
            $answer = $this->getJson($url.$guess)->assertOk()->assertJsonPath('data.invoice_id', $order->invoice_id)->assertJsonPath('data.shipping', null);
            $this->assertSame([], array_filter(self::PRIVATE, fn ($text) => str_contains($answer->getContent(), $text)));
        }
        $this->getJson($url.'?phone=01712345678')->assertOk()->assertJsonPath('data.shipping.address', '77 Hidden Lane');
    }

    public function test_the_mobile_app_tracking_address_cannot_be_tried_endlessly(): void
    {
        $last = 0;
        for ($i = 0; $i < 40 && $last !== 429; $i++) {
            $last = $this->getJson('/api/v1/mobile/orders/track/NONE-'.$i)->getStatusCode();
        }

        $this->assertSame(429, $last);
    }

    public function test_tracking_cannot_be_tried_endlessly(): void
    {
        $last = 0;
        for ($i = 0; $i < 40 && $last !== 429; $i++) {
            $last = $this->get(route('customer.order_track_result').'?invoice_id=NONE-'.$i)->getStatusCode();
        }

        $this->assertSame(429, $last);
    }

    private function customer(string $phone): Customer
    {
        return Customer::create(['name' => 'Customer '.$phone, 'slug' => Str::random(8), 'phone' => $phone, 'email' => $phone.'@shop.test', 'password' => bcrypt('x'), 'verify' => 1, 'status' => 'active']);
    }

    private function order(array $attributes = []): Order
    {
        $order = tap(Order::create([
            'invoice_id' => 'PRV-'.Str::upper(Str::random(8)), 'amount' => 400, 'paid_amount' => 0, 'due_amount' => 400,
            'discount' => 0, 'shipping_charge' => 0, 'customer_id' => null, 'order_status' => 1, 'payment_status' => 'pending',
        ]), fn (Order $order) => $order->forceFill($attributes)->save());
        Shipping::forceCreate(['order_id' => $order->id, 'customer_id' => $order->customer_id ?? 0, 'name' => self::PRIVATE[0], 'phone' => self::PRIVATE[1], 'address' => self::PRIVATE[2], 'area' => 'Dhaka']);

        return $order;
    }
}
