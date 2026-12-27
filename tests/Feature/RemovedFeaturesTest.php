<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 1b: the vendor marketplace, the reseller programme, the mobile app API
 * and the hidden super login are removed; the shop around them keeps working.
 */
class RemovedFeaturesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_mobile_app_api_is_gone(): void
    {
        $this->get('/api/v1/app-config')->assertNotFound();
        $this->get('/api/v1/mobile/products')->assertNotFound();
        $this->postJson('/api/v1/mobile/auth/login', ['phone' => '01700000000', 'password' => 'x'])->assertNotFound();
    }

    public function test_hidden_super_login_is_gone(): void
    {
        $this->get('/super/7575')->assertNotFound();
        $this->assertFalse(Route::has('super.login'));
        $this->assertFalse(Route::has('super.login.submit'));
        $this->assertFalse(Route::has('super.clear'));
    }

    public function test_courier_webhooks_and_admin_cache_clear_stay(): void
    {
        foreach (['redx.webhook', 'steadfast.webhook', 'pathao.webhook', 'admin.clear.cache', 'uddoktapay.ipn', 'url-callback'] as $name) {
            $this->assertTrue(Route::has($name), "Route {$name} must stay");
        }
    }
}
