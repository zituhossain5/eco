<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Laravel's default /register made an account in the staff table and logged it in to the admin panel. */
class PublicStaffRegistrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_visitor_cannot_make_a_staff_account(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Stranger', 'email' => 'stranger@example.test',
            'password' => 'long-enough', 'password_confirmation' => 'long-enough',
        ])->assertNotFound();

        $this->assertFalse(User::where('email', 'stranger@example.test')->exists());
        $this->assertGuest('admin');
    }

    public function test_the_other_login_pages_stay(): void
    {
        foreach (['login', 'admin.password.request', 'admin.password.update', 'customer.register', 'logout'] as $route) {
            $this->assertTrue(app('router')->has($route), $route);
        }
    }
}
