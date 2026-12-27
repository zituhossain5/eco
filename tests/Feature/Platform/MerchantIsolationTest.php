<?php

namespace Tests\Feature\Platform;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Productimage;
use App\Models\User;
use App\Platform\MerchantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/**
 * One store must never see or change another store's data (prompt §2, tests 1 and 2).
 */
class MerchantIsolationTest extends TestCase
{
    use UsesTwoStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    private function makeProduct(string $name, string $slug = 'same-slug', string $code = 'SKU-1'): Product
    {
        $category = Category::create(['name' => 'Tea', 'slug' => 'tea-'.Str::lower(Str::random(6)), 'parent_id' => 0, 'status' => 1]);
        $product = Product::create([
            'name' => $name, 'slug' => $slug, 'category_id' => $category->id, 'product_code' => $code,
            'purchase_price' => 10, 'new_price' => 20, 'stock' => 5, 'status' => 1, 'approval_status' => 'approved',
        ]);
        Productimage::create(['product_id' => $product->id, 'image' => 'public/uploads/product/test-image.jpg', 'image_alt' => $name]);

        return $product;
    }

    private function makeAdmin(string $email): User
    {
        $admin = User::create(['name' => 'Admin', 'email' => $email, 'password' => bcrypt('secret-pass'), 'status' => 1]);
        $admin->assignRole(Role::findOrCreate('Admin', 'admin'));

        return $admin;
    }

    public function test_each_host_reads_its_own_store(): void
    {
        $this->onStore('a', fn () => $this->makeProduct('Alpha Tea'));
        $this->onStore('b', fn () => $this->makeProduct('Beta Tea'));

        $a = $this->get('http://a.saas.test/product/same-slug')->assertOk()->getContent();
        $b = $this->get('http://b.saas.test/product/same-slug')->assertOk()->getContent();

        $this->assertStringContainsString('Alpha Tea', $a);
        $this->assertStringNotContainsString('Beta Tea', $a);
        $this->assertStringContainsString('Beta Tea', $b);
        $this->assertStringNotContainsString('Alpha Tea', $b);
    }

    public function test_same_coupon_code_and_customer_phone_allowed_in_both_stores(): void
    {
        foreach (['a', 'b'] as $store) {
            $this->onStore($store, function () {
                Coupon::create(['code' => 'EID10', 'value' => 10]);
                Customer::create(['name' => 'Rahim', 'phone' => '01711000000', 'status' => 1]);
            });
        }

        foreach (['a', 'b'] as $store) {
            $this->onStore($store, function () {
                $this->assertSame(1, Coupon::where('code', 'EID10')->count());
                $this->assertSame(1, Customer::where('phone', '01711000000')->count());
            });
        }
    }

    public function test_record_id_from_other_store_is_404(): void
    {
        $onlyInB = $this->onStore('b', fn () => $this->makeProduct('Beta Only', 'beta-only', 'B-ONLY'));
        $this->assertFalse($this->onStore('a', fn () => Product::whereKey($onlyInB->id)->exists()));
        $adminA = $this->onStore('a', fn () => $this->makeAdmin('admin@a.test'));

        $this->actingAsAt('a', $adminA)
            ->get("http://a.saas.test/admin/products/{$onlyInB->id}/edit")
            ->assertNotFound();
    }

    public function test_admin_of_a_is_not_admin_at_b(): void
    {
        $adminA = $this->onStore('a', fn () => $this->makeAdmin('admin@a.test'));

        $this->actingAsAt('a', $adminA)->get('http://a.saas.test/admin/dashboard')->assertOk();
        $this->get('http://b.saas.test/admin/dashboard')->assertRedirect('http://b.saas.test/login');
    }

    public function test_copied_session_cookie_does_not_carry_login(): void
    {
        config(['session.driver' => 'file']);
        $base = config('session.cookie');
        $this->onStore('a', fn () => $this->makeAdmin('admin@a.test'));

        $this->post('http://a.saas.test/login', ['email' => 'admin@a.test', 'password' => 'secret-pass'])
            ->assertRedirect();
        $sessionId = $this->app['session']->getId();
        $this->assertNotEmpty($sessionId);

        $this->withCookie("{$base}_m{$this->storeA->id}", $sessionId)
            ->withCookie("{$base}_m{$this->storeB->id}", $sessionId)
            ->get('http://b.saas.test/admin/dashboard')
            ->assertRedirect('http://b.saas.test/login');

        // The same cookie still works where it was issued, so the check above is real.
        $this->get('http://a.saas.test/admin/dashboard')->assertOk();
    }

    public function test_cache_is_separate(): void
    {
        $this->app->make(MerchantContext::class)->forget();
        config(['cache.default' => 'file']);

        $this->onStore('a', fn () => Cache::put('general_setting', 'A', 60));

        $this->assertNull($this->onStore('b', fn () => Cache::get('general_setting')));
        $this->assertSame('A', $this->onStore('a', fn () => Cache::get('general_setting')));
    }

    public function test_unknown_and_reserved_hosts_return_404(): void
    {
        $this->onStore('a', fn () => $this->makeProduct('Alpha Tea'));

        foreach (['http://x.saas.test/', 'http://admin.saas.test/', 'http://saas.test/', 'http://unknown.example.test/product/same-slug'] as $url) {
            $response = $this->get($url)->assertNotFound();
            $this->assertStringNotContainsString('Alpha Tea', $response->getContent(), $url);
        }
    }

    public function test_host_spelling_finds_same_store(): void
    {
        $this->onStore('a', fn () => $this->makeProduct('Alpha Tea'));

        foreach (['http://A.SAAS.TEST/product/same-slug', 'http://a.saas.test./product/same-slug', 'http://a.saas.test:8080/product/same-slug'] as $url) {
            $this->assertStringContainsString('Alpha Tea', $this->get($url)->assertOk()->getContent(), $url);
        }
    }

    public function test_platform_db_down_returns_503_not_default_store(): void
    {
        $this->onStore('a', fn () => $this->makeProduct('Alpha Tea'));
        $this->app->make(MerchantContext::class)->forget();
        $realName = config('database.connections.platform.database');

        config(['database.connections.platform.database' => 'bilaigho_missing_testing']);
        DB::purge('platform');
        try {
            $response = $this->get('http://a.saas.test/product/same-slug');
        } finally {
            config(['database.connections.platform.database' => $realName]);
            DB::purge('platform');
        }

        $response->assertStatus(503);
        $this->assertStringNotContainsString('Alpha Tea', $response->getContent());
        $this->assertStringNotContainsString('Env Store', $response->getContent());
    }

    public function test_disabled_platform_serves_env_database_as_before(): void
    {
        config(['platform.enabled' => false]);
        $this->app->make(MerchantContext::class)->forget();
        $this->makeProduct('Env Tea', 'env-tea', 'ENV-1');

        $this->assertStringContainsString('Env Tea', $this->get('http://anything.example.test/product/env-tea')->assertOk()->getContent());
        $this->assertNull($this->app->make(MerchantContext::class)->current());
    }
}
