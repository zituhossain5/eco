<?php

namespace Tests\Feature\Staff;

use App\Mail\PasswordLinkMail;
use App\Models\Platform\ActivityLog;
use App\Models\Platform\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\MakesSubscriptions;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** Staff choose their own password with a one-time link; nobody types it for them (prompt §5, §6). */
class InviteStaffTest extends TestCase
{
    use MakesStaff, MakesSubscriptions, UsesTwoStores;

    private const A = 'http://a.saas.test';

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        Mail::fake();
        config(['mail.mailers.platform.host' => 'smtp.example.test']);
        [$this->owner, $this->role] = $this->onStore('a', fn () => [$this->owner(), $this->roleWith('orders.view')]);
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_a_new_person_gets_a_link_and_chooses_the_password(): void
    {
        $this->as($this->owner)->get(self::A.'/admin/users/create')->assertOk()->assertDontSee('type="password"', false)->assertSee('link');
        $this->invite('new@shop.test')->assertSessionHasNoErrors()->assertRedirect(self::A.'/admin/users/manage');
        $user = $this->user('new@shop.test');
        $this->assertSame([$this->storeA->id, $user->id], [Invitation::sole()->merchant_id, (int) Invitation::sole()->store_user_id]);
        Mail::assertSent(PasswordLinkMail::class, fn ($mail) => $mail->hasTo('new@shop.test'));
        $this->assertSame(1, ActivityLog::where('action', 'staff.created')->where('merchant_id', $this->storeA->id)->count());

        // Shown once, to copy; the list says that the person did not use it yet.
        $page = $this->get(self::A.'/admin/users/manage')->assertOk()->assertSee('Link not used yet');
        $this->assertSame(1, preg_match('~a\.saas\.test(/admin/invitation/\w+)~', $page->getContent(), $found));
        $this->get(self::A.'/admin/users/manage')->assertDontSee('/admin/invitation/');

        Auth::forgetGuards();
        $this->flushSession();
        $this->post(self::A.$found[1], ['password' => 'my-own-password', 'password_confirmation' => 'my-own-password'])->assertRedirect(self::A.'/login');
        $this->post(self::A.'/login', ['email' => 'new@shop.test', 'password' => 'my-own-password']);
        $this->assertAuthenticated('admin');
        $this->as($this->owner)->get(self::A.'/admin/users/manage')->assertDontSee('Link not used yet');
    }

    public function test_someone_without_a_picture_gets_the_default_one(): void
    {
        foreach ([null, 'public/uploads/default/user.png'] as $image) {
            $path = parse_url((new User(['image' => $image]))->profileImageUrl(), PHP_URL_PATH);
            $this->assertFileExists(base_path(ltrim($path, '/')));
        }
        $this->assertStringEndsWith('/public/uploads/users/me.webp', (new User(['image' => 'public/uploads/users/me.webp']))->profileImageUrl());
    }

    /** An item the store lost is not on the list; switched off for somebody, it stays off when the store gets it back. */
    public function test_an_item_the_list_does_not_show_stays_switched_off(): void
    {
        $person = $this->onStore('a', fn () => $this->staffWith('orders.view', 'products.view'));
        $save = fn (array $ticked) => $this->as($this->owner)->post(self::A.'/admin/users/update', ['hidden_id' => $person->id, 'name' => 'X', 'permissions_sent' => 1, 'permissions' => $ticked])->assertSessionHasNoErrors();
        $save(['products.view']);
        $this->assertSame(0, Artisan::call('merchant:access', ['slug' => 'store-a', '--remove' => ['orders.*']]));
        $save(['products.view']);
        $this->assertSame(0, Artisan::call('merchant:access', ['slug' => 'store-a', '--allow' => ['orders.*']]));

        $this->as($person)->get(self::A.'/admin/orders')->assertForbidden();
        $save(['products.view', 'orders.view']);
        $this->as($person)->get(self::A.'/admin/orders')->assertOk();
    }

    public function test_a_typed_password_is_not_used(): void
    {
        $this->as($this->owner);
        $this->invite('new@shop.test', ['password' => 'typed-by-owner', 'confirm-password' => 'typed-by-owner'])->assertSessionHasNoErrors();
        $this->assertFalse(Hash::check('typed-by-owner', $this->user('new@shop.test')->password));

        $worker = $this->worker();
        $this->get(self::A."/admin/users/{$worker->id}/edit")->assertOk()->assertDontSee('type="password"', false)->assertSee('Send password link');
        $this->post(self::A.'/admin/users/update', ['hidden_id' => $worker->id, 'name' => 'X', 'password' => 'typed-by-owner', 'password_confirmation' => 'typed-by-owner'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('secret-pass', $this->fresh($worker)->password));

        // Your own password is yours to change.
        $this->get(self::A."/admin/users/{$this->owner->id}/edit")->assertOk()->assertSee('type="password"', false);
        $this->post(self::A.'/admin/users/update', ['hidden_id' => $this->owner->id, 'name' => 'Me', 'password' => 'my-new-one', 'password_confirmation' => 'my-new-one'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('my-new-one', $this->fresh($this->owner)->password));
        $this->assertSame(1, ActivityLog::where('action', 'staff.password_changed')->count());
    }

    public function test_only_the_owner_sees_the_link(): void
    {
        $manager = $this->onStore('a', fn () => $this->staffWith('staff.view', 'staff.create', 'staff.edit', 'orders.view'));
        $this->as($manager);
        $this->invite('new@shop.test')->assertSessionHasNoErrors()->assertSessionMissing('link')->assertSessionHas('success');

        config(['mail.mailers.platform.host' => null]);
        $this->link($this->user('new@shop.test'))->assertSessionMissing('link')->assertSessionHas('warning');
        $this->as($this->owner);
        $this->link($this->user('new@shop.test'))->assertSessionHas('link')->assertSessionHas('warning');
    }

    public function test_reset_access_follows_who_may_change_whom(): void
    {
        [$worker, $strong, $manager, $viewer] = $this->onStore('a', fn () => [$this->staffWith('orders.view'), $this->staffWith('funds.view'),
            $this->staffWith('staff.view', 'staff.edit', 'orders.view'), $this->staffWith('staff.view', 'orders.view')]);
        $this->as($manager);
        $this->link($worker)->assertSessionHas('success');
        $this->assertSame(['staff.link_sent', $worker->email, $manager->id], [($log = ActivityLog::latest('id')->first())->action, $log->subject, $log->actor_id]);
        foreach ([$strong, $this->owner, $manager] as $person) {
            $this->link($person)->assertForbidden();
        }
        $this->as($viewer);
        $this->link($worker)->assertForbidden();
        $this->assertSame(1, Invitation::count());

        // Of another store there is no such person.
        $elsewhere = $this->onStore('b', fn () => $this->account(['id' => 77777]));
        $this->as($this->owner);
        $this->link($elsewhere)->assertNotFound();
    }

    public function test_somebody_switched_off_gets_no_link(): void
    {
        $worker = $this->worker();
        $this->onStore('a', fn () => User::find($worker->id)->update(['status' => 0]));
        $this->as($this->owner);
        $this->link($worker)->assertSessionHas('warning');
        $this->assertSame(0, Invitation::count());
        Mail::assertNothingSent();
    }

    public function test_a_full_plan_makes_no_account_and_no_link(): void
    {
        $this->onStore('a', fn () => User::where('id', '!=', $this->owner->id)->update(['status' => 0]));
        $this->period($this->storeA, '2020-01-01', null, ['plan_id' => $this->plan(\App\Access\PermissionCatalog::storeNames(), ['max_staff' => 1])->id]);
        $this->as($this->owner);
        $this->invite('one@shop.test')->assertSessionHasNoErrors();
        $this->invite('two@shop.test')->assertSessionHasErrors('limit');
        $this->assertSame([1, null], [Invitation::count(), $this->user('two@shop.test')]);
        $this->get(self::A.'/admin/users/manage')->assertSee('1 of 1 staff accounts');
    }

    public function test_a_login_made_on_the_employee_page_gets_a_link_too(): void
    {
        $this->as($this->owner)->post(self::A.'/admin/employees/store', ['name' => 'Employee', 'email' => 'hr@shop.test', 'joining_date' => '2026-12-01',
            'basic_salary' => 1000, 'create_user' => 1, 'user_role' => $this->role->id])->assertSessionHasNoErrors()->assertSessionHas('link');
        $this->assertSame($this->user('hr@shop.test')->id, (int) Invitation::sole()->store_user_id);
        $this->assertSame(['staff.created', 'hr@shop.test'], [ActivityLog::latest('id')->first()->action, ActivityLog::latest('id')->first()->subject]);
        $this->get(self::A.'/admin/employees')->assertOk()->assertSee('/admin/invitation/');
    }

    public function test_staff_are_switched_off_and_never_deleted(): void
    {
        $this->assertFalse(Route::has('users.destroy'));
        $this->assertFalse(\App\Access\PermissionCatalog::has('staff.delete'));
        $worker = $this->worker();
        $this->as($this->owner)->post(self::A.'/admin/users/destroy', ['hidden_id' => $worker->id])->assertNotFound();
        $this->assertNotNull($this->fresh($worker));
    }

    private function as(User $user): static
    {
        return $this->actingAsAt('a', $this->fresh($user));
    }

    private function invite(string $email, array $more = [])
    {
        return $this->post(self::A.'/admin/users/save', $more + ['name' => 'New Person', 'email' => $email, 'roles' => [$this->role->name], 'status' => 1]);
    }

    private function link(User $user)
    {
        return $this->post(self::A.'/admin/users/link', ['hidden_id' => $user->id]);
    }

    private function worker(): User
    {
        return $this->onStore('a', fn () => $this->staffWith('orders.view'));
    }

    private function user(string $email): ?User
    {
        return $this->onStore('a', fn () => User::where('email', $email)->first());
    }

    private function fresh(User $user): ?User
    {
        return $this->onStore('a', fn () => User::find($user->id));
    }
}
