<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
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

    public function test_admin_can_still_delete_a_customer_and_old_app_tokens_go_with_it(): void
    {
        $customer = Customer::create(['name' => 'App User', 'phone' => '0171' . random_int(1000000, 9999999), 'password' => bcrypt('x'), 'status' => 'active']);
        DB::table('personal_access_tokens')->insert([
            'id' => (int) DB::table('personal_access_tokens')->max('id') + 1,
            'tokenable_type' => Customer::class, 'tokenable_id' => $customer->id,
            'name' => 'mobile', 'token' => hash('sha256', Str::random(40)), 'abilities' => '["*"]',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->admin(), 'admin')
            ->delete(route('customers.destroy', $customer->id))
            ->assertRedirect();

        $this->assertNull(Customer::find($customer->id));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_type', Customer::class)->where('tokenable_id', $customer->id)->count());
    }

    public function test_courier_webhooks_and_admin_cache_clear_stay(): void
    {
        foreach (['redx.webhook', 'steadfast.webhook', 'pathao.webhook', 'admin.clear.cache', 'uddoktapay.ipn', 'url-callback'] as $name) {
            $this->assertTrue(Route::has($name), "Route {$name} must stay");
        }
    }

    private function admin(): User
    {
        $admin = User::create([
            'name' => 'Removed Features Admin',
            'email' => 'removed-' . Str::uuid() . '@example.test',
            'password' => bcrypt('secret'),
            'status' => 1,
        ]);
        $admin->assignRole(Role::findOrCreate('Admin', 'admin'));

        return $admin;
    }
}
