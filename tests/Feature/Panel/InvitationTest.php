<?php

namespace Tests\Feature\Panel;

use App\Models\Platform\Invitation;
use App\Models\User;
use App\Platform\Invitations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** One-time links to set a password (prompt §6). */
class InvitationTest extends TestCase
{
    use MakesStaff, UsesPanel, UsesTwoStores;

    private const NEW = ['password' => 'my-own-password', 'password_confirmation' => 'my-own-password'];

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

    public function test_a_system_account_sets_its_password_with_the_link_once(): void
    {
        $user = $this->systemUser('staff', [], ['password' => null, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
        $url = app(Invitations::class)->forSystemUser($user);
        $this->assertStringStartsWith(self::PANEL.'/system/invitation/', str_replace('https:', 'http:', $url));
        $this->assertStringNotContainsString(basename($url), Invitation::sole()->toJson(), 'only a hash is stored');
        $url = $this->panel('invitation/'.basename($url));

        $this->get($url)->assertOk()->assertSee($user->email);
        $this->post($url, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($url, self::NEW)->assertRedirect($this->panel('login'));
        $this->assertTrue(Hash::check('my-own-password', $user->fresh()->password));

        $this->get($url)->assertNotFound();
        $this->post($url, ['password' => 'second-password', 'password_confirmation' => 'second-password'])->assertNotFound();
        $this->assertTrue(Hash::check('my-own-password', $user->fresh()->password));
    }

    public function test_a_store_owner_sets_the_password_on_the_store_address_even_when_locked(): void
    {
        [$owner, $other] = $this->onStore('a', fn () => [$this->owner(), $this->staffWith('orders.view')]);
        $url = app(Invitations::class)->forStoreUser($this->storeA, $owner->id, $owner->email);
        $path = '/admin/invitation/'.basename($url);
        $this->assertStringEndsWith("a.saas.test{$path}", $url);
        $this->storeA->update(['status' => 'suspended']);

        $this->get("http://b.saas.test{$path}")->assertNotFound();
        $this->get("http://a.saas.test{$path}")->assertOk()->assertSee($owner->email);
        $this->post("http://a.saas.test{$path}", self::NEW)->assertRedirect('http://a.saas.test/login');

        $this->onStore('a', function () use ($owner, $other) {
            $this->assertTrue(Hash::check('my-own-password', User::find($owner->id)->password));
            $this->assertTrue(Hash::check('secret-pass', User::find($other->id)->password));
        });
        $this->get("http://a.saas.test{$path}")->assertNotFound();
    }

    public function test_links_expire_and_a_new_link_replaces_the_old_one(): void
    {
        $user = $this->systemUser('staff');
        $old = basename(app(Invitations::class)->forSystemUser($user));
        $new = basename(app(Invitations::class)->forSystemUser($user));

        $this->get($this->panel("invitation/{$old}"))->assertNotFound();
        $this->get($this->panel("invitation/{$new}"))->assertOk();
        $this->travel(73)->hours();
        $this->get($this->panel("invitation/{$new}"))->assertNotFound();
        $this->get($this->panel('invitation/anything'))->assertNotFound();
    }

    public function test_a_new_password_ends_the_store_accounts_other_sessions(): void
    {
        $owner = $this->onStore('a', fn () => $this->owner());
        $owner->forceFill(['remember_token' => 'old-token'])->save();
        $page = 'http://a.saas.test/admin/coupon/manage';
        $this->actingAsAt('a', $owner)->get($page)->assertOk();

        Auth::forgetGuards(); // somebody else's browser
        $this->onStore('a', fn () => User::find($owner->id)->update(['password' => Hash::make('changed-elsewhere')]));
        $fresh = $this->onStore('a', fn () => User::find($owner->id));
        $this->assertNotSame('old-token', $fresh->remember_token);
        Auth::guard('admin')->setUser($fresh);
        $this->get($page)->assertRedirect('http://a.saas.test/login');

        // Changing it yourself keeps you logged in here.
        $this->flushSession();
        $this->actingAsAt('a', $fresh)->get($page)->assertOk();
        $this->post('http://a.saas.test/admin/new-password', ['old_password' => 'changed-elsewhere', 'new_password' => 'mine-again-1', 'confirm_password' => 'mine-again-1'])->assertRedirect();
        Auth::guard('admin')->setUser($this->onStore('a', fn () => User::find($owner->id)));
        $this->get($page)->assertOk();
    }

    public function test_a_link_dies_when_the_email_or_the_password_changes(): void
    {
        $user = $this->systemUser('staff');
        foreach ([['email' => 'corrected@system.test'], ['password' => 'chosen-meanwhile']] as $change) {
            $token = basename(app(Invitations::class)->forSystemUser($user));
            $user->forceFill(['name' => 'Other name'.count($change)])->save();
            $this->get($this->panel("invitation/{$token}"))->assertOk();
            $user->forceFill($change)->save();
            $this->get($this->panel("invitation/{$token}"))->assertNotFound();
        }

        $owner = $this->onStore('a', fn () => $this->owner());
        $token = basename(app(Invitations::class)->forStoreUser($this->storeA, $owner->id, $owner->email));
        $this->get("http://a.saas.test/admin/invitation/{$token}")->assertOk();
        $this->onStore('a', fn () => User::find($owner->id)->forceFill(['email' => 'corrected@shop.test'])->save());
        $this->get("http://a.saas.test/admin/invitation/{$token}")->assertNotFound();
    }

    public function test_a_store_link_uses_the_platform_address_of_the_store(): void
    {
        $owner = $this->onStore('a', fn () => $this->owner());
        $this->storeA->domains()->update(['is_primary' => false]);
        $this->storeA->domains()->create(['host' => 'shop-a.example.test', 'type' => 'custom', 'is_primary' => true]);
        $this->assertStringContainsString('//a.saas.test/admin/invitation/', app(Invitations::class)->forStoreUser($this->storeA, $owner->id, $owner->email));
    }
}
