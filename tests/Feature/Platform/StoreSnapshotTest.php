<?php

namespace Tests\Feature\Platform;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** Prompt §8 test 15: proof that moving a store onto the platform lost nothing. */
class StoreSnapshotTest extends TestCase
{
    use UsesTwoStores;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->file = storage_path('framework/testing/snapshot-'.getmypid().'.json');
        $this->onStore('b', function () {
            $this->makeProduct('Snapshot Tea', 'snapshot-tea');
            Order::forceCreate(['invoice_id' => 'SNAP1', 'amount' => 500, 'discount' => 0, 'shipping_charge' => 60, 'order_status' => 1]);
        });
        config(['app.url' => 'https://b.saas.test']);
    }

    protected function tearDown(): void
    {
        File::delete($this->file);
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_nothing_changed_is_reported_as_the_same(): void
    {
        $this->save();
        $saved = json_decode(File::get($this->file), true);
        $this->assertSame(1, $saved['rows']['products']);
        $this->assertSame('1 orders, amount 500.00, paid 0.00', $saved['orders']['status 1']);
        $this->assertContains('/product/snapshot-tea', $saved['addresses']);

        // Rows that the move itself adds are not counted as a change.
        $this->onStore('b', fn () => DB::table('store_settings')->insert(['key' => 'snap', 'value' => 'x']));
        $this->compare()->expectsOutputToContain('Nothing is different.')->assertSuccessful();
    }

    public function test_a_lost_order_a_changed_amount_and_a_changed_address_are_found(): void
    {
        $this->save();
        $this->onStore('b', function () {
            Order::where('invoice_id', 'SNAP1')->update(['amount' => 499]);
            Product::where('slug', 'snapshot-tea')->update(['slug' => 'other-tea']);
            DB::table('productimages')->delete();
        });

        $this->compare()
            ->expectsOutputToContain('status 1: 1 orders, amount 500.00, paid 0.00 → 1 orders, amount 499.00, paid 0.00')
            ->expectsOutputToContain('gone: /product/snapshot-tea')
            ->expectsOutputToContain('new: /product/other-tea')
            ->expectsOutputToContain('productimages: 1 → 0')
            ->assertFailed();
    }

    public function test_a_missing_file_is_an_error_and_the_database_is_only_read(): void
    {
        $this->onStore('b', fn () => null);
        $this->artisan('store:snapshot', ['--compare' => $this->file])->expectsOutputToContain('not found')->assertFailed();

        $written = [];
        DB::listen(function ($query) use (&$written) {
            preg_match('/^\s*(select|show)/i', $query->sql) || $written[] = $query->sql;
        });
        $this->save();
        $this->assertSame([], $written);
    }

    private function save(): void
    {
        $this->onStore('b', fn () => null);
        $this->artisan('store:snapshot', ['--save' => $this->file])->assertSuccessful();
    }

    private function compare()
    {
        $this->onStore('b', fn () => null);

        return $this->artisan('store:snapshot', ['--compare' => $this->file]);
    }
}
