<?php

namespace Tests\Feature\Platform;

use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** Fixed texts of one shop must not appear in another store. */
class NoOldShopLinksTest extends TestCase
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

    public function test_bilai_para_is_not_in_any_store(): void
    {
        foreach (['http://a.saas.test/', 'http://b.saas.test/', 'http://b.saas.test/blogs'] as $page) {
            $this->get($page)->assertOk()->assertSee('Useful Link')->assertDontSee('Bilai Para');
        }
    }

    public function test_why_choose_eco_earth_is_only_on_the_home_page_of_eco_earth_bd(): void
    {
        $texts = ['Why Choose', 'Eco Earth BD ?', 'authentic spices', 'bottomBanner1'];
        foreach (['http://a.saas.test/', 'http://b.saas.test/'] as $page) {
            $home = $this->get($page)->assertOk()->assertSee('Useful Link');
            foreach ($texts as $text) {
                $home->assertDontSee($text);
            }
        }

        // Eco Earth BD is the store from before the platform: it has no storage_key.
        $this->storeA->update(['storage_key' => null]);
        $this->get('http://a.saas.test/')->assertOk()->assertSee($texts);

        // The code can also run as one shop, with the platform off.
        config(['platform.enabled' => false]);
        $this->get('http://localhost/')->assertOk()->assertSee($texts);
    }
}
