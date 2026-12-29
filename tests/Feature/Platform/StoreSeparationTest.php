<?php

namespace Tests\Feature\Platform;

use App\Http\Middleware\AdminMiddleware;
use App\Models\Customer;
use App\Models\Order;
use App\Platform\MerchantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/**
 * Prompt §8 test 1: people of store A try the record numbers of store B on every address that takes one.
 * Two things are checked: no page shows anything of B, and the app never even talks to B's database.
 */
class StoreSeparationTest extends TestCase
{
    use UsesTwoStores;

    /** A number that exists only in store B. */
    private const ID = 7654321;

    private const MARK = 'ONLY-IN-STORE-B';

    /** @var string[] */
    private array $askedStoreB = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        config(['app.debug' => false]); // the developers' error page prints this test's own queries
        Http::fake();
        Mail::fake();

        $this->onStore('b', function () {
            $product = $this->makeProduct(self::MARK, 'only-in-store-b', self::MARK);
            DB::table('productimages')->where('product_id', $product->id)->update(['product_id' => self::ID]);
            DB::table('products')->where('id', $product->id)->update(['id' => self::ID]);
            $customer = Customer::forceCreate(['name' => self::MARK, 'slug' => 'b', 'phone' => '01755555555', 'password' => 'x', 'status' => 'active']);
            DB::table('customers')->where('id', $customer->id)->update(['id' => self::ID]);
            $order = Order::forceCreate(['invoice_id' => self::ID, 'amount' => 777, 'discount' => 0, 'shipping_charge' => 0, 'customer_id' => self::ID, 'order_status' => 1, 'note' => self::MARK]);
            DB::table('orders')->where('id', $order->id)->update(['id' => self::ID]);
            DB::table('coupons')->insert(['id' => self::ID, 'code' => self::MARK, 'type' => 'flat', 'value' => 5, 'status' => 1]);
            DB::table('users')->where('id', $this->makeAdmin('owner@b.test')->id)->update(['name' => self::MARK]);
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_a_store_owner_cannot_reach_another_store_by_changing_a_number(): void
    {
        $owner = $this->onStore('a', fn () => $this->makeAdmin('owner@a.test'));
        $before = $this->storeBRows();
        $this->watchStoreB();
        $this->actingAsAt('a', $owner);

        $tried = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $takesARecord = str_contains($route->uri(), '{') || preg_match('~update|destroy|delete|inactive|status~', $route->uri());
            if (! $takesARecord || ! in_array(AdminMiddleware::class, Route::gatherRouteMiddleware($route), true)) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $this->ask($method, preg_replace('~\{[^}]+\}~', (string) self::ID, $route->uri()));
                $tried++;
            }
        }

        $this->assertSame(200, $this->ask('GET', 'admin/dashboard'), 'still logged in, so the tries above were real');
        $this->assertGreaterThan(200, $tried);
        $this->assertSame([], $this->askedStoreB);
        $this->assertSame($before, $this->storeBRows());
    }

    public function test_lists_and_downloads_hold_only_the_own_store(): void
    {
        $owner = $this->onStore('a', fn () => $this->makeAdmin('owner@a.test'));
        $this->watchStoreB();
        $this->actingAsAt('a', $owner);

        foreach (['admin/dashboard', 'admin/inhouse-products/manage', 'admin/order/all', 'admin/customer', 'admin/coupon/manage', 'admin/users/manage',
            'admin/fund/export', 'admin/fund/export/pdf', 'admin/expenses/export', 'admin/purchases/export'] as $address) {
            $this->assertSame(200, $this->ask('GET', $address), $address);
        }
        $this->assertSame([], $this->askedStoreB);
    }

    public function test_a_customer_cannot_reach_another_store_by_changing_a_number(): void
    {
        $customer = $this->onStore('a', fn () => Customer::forceCreate(['name' => 'Buyer A', 'slug' => 'a', 'phone' => '01755555555', 'password' => 'x', 'status' => 'active']));
        $before = $this->storeBRows();
        $this->watchStoreB();
        $this->onStore('a', fn () => null);
        $this->actingAs($customer, 'customer');

        $tried = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! preg_match('~^(customer|product|page|blog|category|brand|campaign|digital-download|invoice|delivery)/.*\{|^customer/(invoice|order-track)~', $route->uri()) || str_contains($route->uri(), 'auth/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $this->ask($method, preg_replace('~\{[^}]+\}~', (string) self::ID, $route->uri()));
                $tried++;
            }
        }

        $this->assertGreaterThan(15, $tried);
        $this->assertSame([], $this->askedStoreB);
        $this->assertSame($before, $this->storeBRows());
    }

    private function ask(string $method, string $address): int
    {
        // Forms send the number under one of these names.
        $form = ['id' => self::ID, 'hidden_id' => self::ID, 'order_id' => self::ID, 'invoice_id' => self::ID, 'product_id' => self::ID, 'customer_id' => self::ID, 'order_ids' => [self::ID], 'product_ids' => [self::ID], 'phone' => '01755555555', 'status' => 1];
        $response = $this->call($method, 'http://a.saas.test/'.$address, $form);
        $base = $response->baseResponse;
        $content = $base instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $response->streamedContent() : (string) $base->getContent();
        $this->assertStringNotContainsString(self::MARK, $content, $method.' '.$address);

        return $response->getStatusCode();
    }

    private function watchStoreB(): void
    {
        $storeB = app(MerchantContext::class)->connectionFor($this->storeB);
        DB::listen(function ($query) use ($storeB) {
            if ($query->connectionName === $storeB || str_contains($query->sql, self::storeBDatabase())) {
                $this->askedStoreB[] = $query->sql;
            }
        });
    }

    /** Every row of store B that these requests could have touched, read without going through the app. */
    private function storeBRows(): array
    {
        $connection = DB::connection(app(MerchantContext::class)->connectionFor($this->storeB));
        $rows = [];
        foreach (['products', 'productimages', 'customers', 'orders', 'coupons', 'users'] as $table) {
            $rows[$table] = md5(json_encode($connection->table($table)->orderBy('id')->get()));
        }
        $this->askedStoreB = [];

        return $rows;
    }
}
