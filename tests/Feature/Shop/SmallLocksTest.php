<?php

namespace Tests\Feature\Shop;

use App\Models\Category;
use App\Models\DeliveryBoy;
use App\Models\IncompleteOrder;
use App\Models\ManualPaymentGateway;
use App\Models\Product;
use App\Models\User;
use Cart;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Limits on tries, safe file endings, and prices that never come from the browser. */
class SmallLocksTest extends TestCase
{
    use DatabaseTransactions;

    /** @var string[] files the tests uploaded, relative to public/ */
    private array $uploaded = [];

    protected function tearDown(): void
    {
        File::delete(array_map('public_path', $this->uploaded));
        parent::tearDown();
    }

    public function test_the_old_laravel_password_pages_are_gone(): void
    {
        foreach (['password.request', 'password.email', 'password.reset', 'password.update', 'password.confirm', 'verification.notice'] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }
        $this->get('/password/reset')->assertNotFound();
        $this->assertTrue(Route::has('admin.password.request') && Route::has('admin.password.reset'));
    }

    public function test_guessing_is_stopped(): void
    {
        $rider = $this->rider();
        $tries = [
            '/delivery/login' => ['phone' => $rider->phone, 'password' => 'wrong'],
            '/admin/forgot-password' => ['email' => 'nobody@example.test'],
            '/admin/reset-password' => ['token' => 'x', 'email' => 'nobody@example.test', 'password' => 'long-enough', 'password_confirmation' => 'long-enough'],
            '/cart/apply-coupon' => ['coupon_code' => 'GUESS'],
            '/complaint-store' => ['name' => 'x'],
            '/newsletter/subscribe' => ['email' => 'bad'],
            '/api/v1/mobile/auth/login' => ['login' => '01700000000', 'password' => 'wrong'],
        ];

        foreach ($tries as $url => $input) {
            $status = 0;
            for ($i = 0; $i < 40 && $status !== 429; $i++) {
                $status = $this->post($url, $input)->getStatusCode();
            }
            $this->assertSame(429, $status, $url);
        }
    }

    public function test_one_blocked_rider_number_does_not_block_another_rider(): void
    {
        [$first, $second] = [$this->rider(), $this->rider()];
        for ($i = 0; $i < 12; $i++) {
            $last = $this->post('/delivery/login', ['phone' => $first->phone, 'password' => 'wrong']);
        }
        $last->assertStatus(429);

        $this->post('/delivery/login', ['phone' => $second->phone, 'password' => 'rider-pass'])->assertRedirect(route('delivery.dashboard'));
    }

    public function test_a_rider_photo_gets_the_ending_of_its_contents(): void
    {
        $rider = $this->rider();

        $this->actingAs($rider, 'delivery_boy')->post('/delivery/profile', ['name' => 'R', 'phone' => $rider->phone, 'image' => $this->pictureNamed('page.html')])->assertRedirect();

        $path = $this->remember($rider->fresh()->image);
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertFileExists(public_path($path));
    }

    public function test_a_payment_logo_gets_the_ending_of_its_contents_and_svg_is_refused(): void
    {
        $admin = $this->owner();
        $save = fn (UploadedFile $logo) => $this->actingAs($admin, 'admin')->post('/admin/paymentgeteway/manual-save', ['title' => 'Logo test', 'status' => 1, 'logo' => $logo]);

        $save($this->pictureNamed('page.html'))->assertSessionHasNoErrors();
        $path = $this->remember(ManualPaymentGateway::where('title', 'Logo test')->value('logo'));
        $this->assertStringEndsWith('.jpg', $path);

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $save($svg)->assertSessionHasErrors('logo');
        $this->assertSame(1, ManualPaymentGateway::where('title', 'Logo test')->count());
    }

    public function test_an_unfinished_order_keeps_the_prices_of_the_cart(): void
    {
        $product = Product::create([
            'name' => 'Real tea', 'slug' => 'real-tea-'.Str::random(5), 'product_code' => Str::random(8), 'purchase_price' => 100, 'new_price' => 250, 'stock' => 9, 'status' => 1, 'approval_status' => 'approved',
            'category_id' => Category::create(['name' => 'T', 'slug' => 't-'.Str::random(5), 'parent_id' => 0, 'status' => 1])->id,
        ]);
        Cart::instance('shopping')->add(['id' => $product->id, 'name' => 'Real tea', 'qty' => 2, 'price' => 250, 'options' => ['slug' => $product->slug, 'image' => 'public/uploads/x.jpg']]);

        $this->postJson('/incomplete-order/store', [
            'name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Dhaka',
            'items' => [['id' => $product->id, 'name' => 'Fake', 'qty' => 50, 'price' => 1, 'image' => 'https://evil.test/x.png']],
            'checkout_meta' => ['discount' => 499, 'shipping_charge' => -10, 'location_label' => 'Dhaka'],
            'total_amount' => 1, 'product_link' => 'javascript:alert(1)', 'product_image' => 'https://evil.test/x.png',
        ])->assertOk()->assertJson(['status' => 'success']);

        $saved = IncompleteOrder::where('phone', '01712345678')->firstOrFail();
        $item = $saved->line_items[0];
        $this->assertSame([$product->id, 'Real tea', 2, 250.0], [(int) $item['id'], $item['name'], (int) $item['qty'], (float) $item['price']]);
        $this->assertSame([500.0, 0.0, 0.0], [(float) $saved->total_amount, (float) $saved->checkout_meta['discount'], (float) $saved->checkout_meta['shipping_charge']]);
        $this->assertStringNotContainsString('evil.test', json_encode($saved->getAttributes()));
        $this->assertStringNotContainsString('javascript:', json_encode($saved->getAttributes()));
    }

    private function owner(): User
    {
        $user = User::forceCreate(['id' => max(1000, (int) User::max('id') + 1), 'name' => 'Admin', 'email' => Str::uuid().'@example.test', 'password' => bcrypt('secret-pass'), 'status' => 1]);

        return tap($user)->assignRole(Role::findOrCreate('admin', 'admin'));
    }

    private function rider(): DeliveryBoy
    {
        return DeliveryBoy::forceCreate(['name' => 'Rider', 'phone' => '018'.random_int(10000000, 99999999), 'password' => bcrypt('rider-pass'), 'status' => 1]);
    }

    /** A real JPEG whose name asks for another file type. */
    private function pictureNamed(string $name): UploadedFile
    {
        $file = tempnam(sys_get_temp_dir(), 'pic');
        imagejpeg(imagecreatetruecolor(20, 20), $file);

        return new UploadedFile($file, $name, 'image/jpeg', null, true);
    }

    private function remember(?string $path): string
    {
        return $this->uploaded[] = preg_replace('~^public/~', '', (string) $path);
    }
}
