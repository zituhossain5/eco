<?php

namespace Tests\Feature\Panel;

use App\Platform\MerchantContext;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** The panel answers only on its own address, and nothing of a store answers there. */
class PanelHostTest extends TestCase
{
    use UsesPanel, UsesTwoStores;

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

    public function test_the_panel_address_opens_the_login_page_on_the_platform_database(): void
    {
        $this->get(self::PANEL)->assertRedirect(self::PANEL.'/system');
        $this->get($this->panel(''))->assertRedirect($this->panel('login'));

        $storeQueries = [];
        DB::listen(function ($query) use (&$storeQueries) {
            if ($query->connectionName !== 'platform') {
                $storeQueries[] = "{$query->connectionName}: {$query->sql}";
            }
        });
        $response = $this->get($this->panel('login'))->assertOk()->assertSee('System admin');

        $this->assertSame([], $storeQueries);
        $this->assertSame('platform', DB::getDefaultConnection());
        $this->assertTrue(app(MerchantContext::class)->isPanel());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertContains('platform_session', array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies()));
    }

    public function test_store_addresses_do_not_exist_on_the_panel_address(): void
    {
        foreach (['/login', '/admin/dashboard', '/shop', '/checkout', '/cart', '/sitemap.xml', '/robots.txt', '/api/redx/webhook', '/systemx'] as $path) {
            $this->get(self::PANEL.$path)->assertNotFound();
        }
        $this->post(self::PANEL.'/login', ['email' => 'a@b.test', 'password' => 'x'])->assertNotFound();
    }

    public function test_the_panel_does_not_exist_on_other_addresses(): void
    {
        foreach (['http://a.saas.test', 'http://saas.test', 'http://www.saas.test', 'http://unknown.test'] as $host) {
            $this->get("{$host}/system")->assertNotFound();
            $this->get("{$host}/system/login")->assertNotFound();
        }

        // Also not on a locked store, and the lock still answers there.
        $this->storeA->update(['status' => 'suspended']);
        $this->get('http://a.saas.test/system/login')->assertStatus(503);
    }

    public function test_without_the_platform_there_is_no_panel(): void
    {
        config(['platform.enabled' => false]);
        $this->app->make(MerchantContext::class)->forget();

        $this->get(self::PANEL.'/system/login')->assertNotFound();
        $this->get('http://a.saas.test/system')->assertNotFound();
    }

    public function test_the_panel_works_while_every_store_is_locked(): void
    {
        foreach ([$this->storeA, $this->storeB] as $store) {
            $store->update(['status' => 'suspended']);
        }

        $this->get($this->panel('login'))->assertOk();
        $this->onPanel($this->systemUser())->get($this->panel(''))->assertOk();
    }
}
