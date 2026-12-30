<?php

namespace Tests\Feature\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** The database server has a limit on open connections, so a page keeps only the one of its store. */
class PlatformConnectionTest extends TestCase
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

    public function test_a_shop_page_runs_without_an_open_platform_connection(): void
    {
        $open = null;
        Route::get('connection-check', function () use (&$open) {
            $open = DB::connection('platform')->getRawPdo() instanceof \PDO;

            return 'ok';
        });

        $this->get('http://b.saas.test/connection-check')->assertOk();
        $this->assertFalse($open, 'closed before the page starts');

        $this->get('http://b.saas.test/')->assertOk();
        $this->assertNotInstanceOf(\PDO::class, DB::connection('platform')->getRawPdo(), 'and the home page does not open it again');
    }

    public function test_a_page_that_needs_the_platform_opens_it_again(): void
    {
        Route::get('connection-check', fn () => DB::connection('platform')->table('merchants')->where('slug', 'store-b')->value('name'));

        $this->get('http://b.saas.test/connection-check')->assertOk()->assertSee('Store B');
    }
}
