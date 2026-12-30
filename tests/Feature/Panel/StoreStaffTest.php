<?php

namespace Tests\Feature\Panel;

use App\Access\AccessControl;
use App\Mail\PasswordLinkMail;
use App\Models\Platform\ActivityLog;
use App\Models\Platform\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** A store's accounts seen from the system admin panel (prompt §3: transfer or remove the owner). */
class StoreStaffTest extends TestCase
{
    use MakesStaff, UsesPanel, UsesTwoStores;

    private User $owner;

    private User $staff;

    private Role $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        Mail::fake();
        config(['mail.mailers.platform.host' => 'smtp.example.test']);
        $this->onStore('a', function () {
            User::where('status', 1)->update(['status' => 0]); // the shared test database may hold accounts
            $this->owner = $this->owner();
            $this->staff = $this->staffWith('orders.view');
            $this->admin = Role::findByName('Admin', 'admin');
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_the_list_shows_this_stores_accounts_only(): void
    {
        $other = $this->onStore('b', fn () => $this->owner());
        $this->onPanel($this->systemUser())->get($this->url())->assertOk()
            ->assertSee($this->owner->email)->assertSee($this->staff->email)->assertSee('Store owner')->assertDontSee($other->email);
    }

    public function test_a_password_link_is_emailed_and_only_a_system_admin_sees_it(): void
    {
        $this->onPanel($this->systemUser())->post($this->url("/{$this->owner->id}/link"))->assertSessionHasNoErrors()->assertSessionHas('link');
        $this->assertSame($this->owner->id, (int) Invitation::sole()->store_user_id);
        Mail::assertSent(PasswordLinkMail::class, fn ($mail) => $mail->hasTo($this->owner->email));

        $this->onPanel($this->systemUser('staff', ['platform.merchants.view', 'platform.merchants.manage']))
            ->post($this->url("/{$this->owner->id}/link"))->assertSessionHasNoErrors()->assertSessionMissing('link');

        // Without a mail account the admin still gets the link; staff are told it was not sent.
        config(['mail.mailers.platform.host' => null]);
        $this->post($this->url("/{$this->owner->id}/link"))->assertSessionHas('warning')->assertSessionMissing('link');
        $this->post($this->url('/999999/link'))->assertNotFound();
    }

    public function test_role_and_status_can_be_changed(): void
    {
        $this->onPanel($this->systemUser())->put($this->url("/{$this->staff->id}"), ['role_id' => $this->admin->id, 'active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(app(AccessControl::class)->isOwner($this->fresh($this->staff)));

        // Now the first owner may go.
        $this->put($this->url("/{$this->owner->id}"), ['role_id' => $this->admin->id, 'active' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $this->fresh($this->owner)->status);
        $log = ActivityLog::orderByDesc('id')->first();
        $this->assertSame(['staff.updated', $this->storeA->id, $this->owner->email], [$log->action, $log->merchant_id, $log->subject]);

        $otherRole = $this->onStore('b', fn () => $this->roleWith('orders.view'));
        $this->onPanel($this->systemUser())->put($this->url("/{$this->staff->id}"), ['role_id' => $otherRole->id + 100000, 'active' => 1])->assertSessionHasErrors('role_id');
    }

    public function test_a_store_always_keeps_an_active_owner(): void
    {
        $role = $this->onStore('a', fn () => $this->roleWith('orders.view'));
        $this->onPanel($this->systemUser());
        $this->put($this->url("/{$this->owner->id}"), ['role_id' => $this->admin->id, 'active' => 0])->assertSessionHasErrors();
        $this->put($this->url("/{$this->owner->id}"), ['role_id' => $role->id, 'active' => 1])->assertSessionHasErrors();
        $owner = $this->fresh($this->owner);
        $this->assertSame(1, (int) $owner->status);
        $this->assertTrue(app(AccessControl::class)->isOwner($owner));
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_a_new_account_for_example_a_new_owner(): void
    {
        $this->onPanel($this->systemUser());
        $this->post($this->url(), ['name' => 'New owner', 'email' => $this->staff->email, 'role_id' => $this->admin->id])->assertSessionHasErrors('email');
        $this->post($this->url(), ['name' => 'New owner', 'email' => 'New@Shop.test', 'role_id' => $this->admin->id])->assertSessionHasNoErrors()->assertSessionHas('link');

        $user = $this->onStore('a', fn () => User::with('roles')->where('email', 'new@shop.test')->sole());
        $this->assertTrue(app(AccessControl::class)->isOwner($user));
        $this->assertSame(0, $this->onStore('b', fn () => User::where('email', 'new@shop.test')->count()));
        Mail::assertSent(PasswordLinkMail::class, fn ($mail) => $mail->hasTo('new@shop.test'));
    }

    public function test_only_a_system_admin_changes_who_may_enter_a_store(): void
    {
        $this->onPanel($this->systemUser('staff', ['platform.merchants.view', 'platform.merchants.manage']));
        $this->post($this->url(), ['name' => 'Me', 'email' => 'me@system.test', 'role_id' => $this->admin->id])->assertForbidden();
        $this->put($this->url("/{$this->staff->id}"), ['role_id' => $this->admin->id, 'active' => 1])->assertForbidden();
        $this->get($this->url())->assertOk()->assertDontSee('Add account')->assertSee('Password link');
    }

    public function test_the_first_account_is_always_an_owner_so_its_role_cannot_be_taken(): void
    {
        $first = $this->onStore('a', fn () => User::find(1) ?? $this->account(['id' => 1]));
        $role = $this->onStore('a', fn () => $this->roleWith('orders.view'));
        $this->onPanel($this->systemUser())->put($this->url("/{$first->id}"), ['role_id' => $role->id, 'active' => 1])->assertSessionHasErrors('role_id');
    }

    public function test_switching_an_account_off_and_on_keeps_all_its_roles(): void
    {
        $this->onStore('a', fn () => User::find($this->staff->id)->assignRole($this->roleWith('products.view')));
        $roles = $this->fresh($this->staff)->roles;
        $this->assertCount(2, $roles);
        $this->onPanel($this->systemUser());
        foreach ([0, 1] as $active) {
            $this->put($this->url("/{$this->staff->id}"), ['role_id' => $roles->first()->id, 'active' => $active])->assertSessionHasNoErrors();
            $this->assertSame($active, (int) $this->fresh($this->staff)->status);
            $this->assertEqualsCanonicalizing($roles->pluck('id')->all(), $this->fresh($this->staff)->roles->pluck('id')->all());
        }

        // Another role replaces them all.
        $this->put($this->url("/{$this->staff->id}"), ['role_id' => $roles->last()->id, 'active' => 1])->assertSessionHasNoErrors();
        $this->assertSame([$roles->last()->id], $this->fresh($this->staff)->roles->pluck('id')->all());
    }

    private function url(string $path = ''): string
    {
        return $this->panel("stores/{$this->storeA->id}/staff{$path}");
    }

    private function fresh(User $user): User
    {
        return User::on('store_'.$this->storeA->id)->with('roles')->findOrFail($user->id);
    }
}
