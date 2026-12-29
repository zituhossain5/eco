<?php

namespace Tests\Feature\Platform;

use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** "Bilai Para" belonged to the shop this code was first made for. */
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
}
