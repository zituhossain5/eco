<?php

namespace Tests\Feature\Panel;

use App\Models\Platform\PlatformUser;
use App\Support\Totp;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\MakesStaff;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/** System accounts: password and second step, both (prompt §6). */
class PanelLoginTest extends TestCase
{
    use MakesStaff, UsesPanel, UsesTwoStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    public function test_the_password_alone_opens_nothing(): void
    {
        $user = $this->systemUser();
        $this->password($user)->assertRedirect($this->panel('two-factor'));

        $this->assertTrue(Auth::guard('platform')->guest());
        $this->get($this->panel(''))->assertRedirect($this->panel('login'));
        $this->get($this->panel('two-factor'))->assertOk();

        $this->post($this->panel('two-factor'), ['code' => $this->code($user)])->assertRedirect($this->panel(''));
        $this->get($this->panel(''))->assertOk();
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_wrong_password_unknown_and_switched_off_accounts_get_the_same_answer(): void
    {
        $user = $this->systemUser();
        $off = $this->systemUser('admin', [], ['is_active' => false]);
        $invited = $this->systemUser('staff', [], ['password' => null]);

        foreach ([[$user->email, 'wrong'], ['nobody@system.test', 'system-secret'], [$off->email, 'system-secret'], [$invited->email, '']] as [$email, $password]) {
            $this->from($this->panel('login'))->post($this->panel('login'), ['email' => $email, 'password' => $password ?: ' '])
                ->assertRedirect($this->panel('login'))->assertSessionHasErrors();
            $this->get($this->panel('two-factor'))->assertRedirect($this->panel('login'));
        }
    }

    public function test_too_many_wrong_passwords_and_codes_are_stopped(): void
    {
        $user = $this->systemUser();
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->panel('login'), ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->password($user)->assertSessionHasErrors('email');
        $this->get($this->panel('two-factor'))->assertRedirect($this->panel('login'));

        $this->travel(2)->minutes();
        $this->password($user)->assertRedirect($this->panel('two-factor'));
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->panel('two-factor'), ['code' => '000000'])->assertRedirect();
        }
        // Five wrong codes: even the right one is refused, also after typing the password again.
        $this->post($this->panel('two-factor'), ['code' => $this->code($user)]);
        $this->assertTrue(Auth::guard('platform')->guest());
        $this->password($user);
        $this->post($this->panel('two-factor'), ['code' => $this->code($user)]);
        $this->assertTrue(Auth::guard('platform')->guest());
    }

    public function test_a_code_works_once(): void
    {
        $user = $this->systemUser();
        $code = $this->code($user);
        $this->password($user);
        $this->post($this->panel('two-factor'), ['code' => $code])->assertRedirect($this->panel(''));
        $this->post($this->panel('logout'))->assertRedirect($this->panel('login'));

        $this->password($user);
        $this->post($this->panel('two-factor'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertTrue(Auth::guard('platform')->guest());
    }

    public function test_the_first_login_sets_up_the_second_step_and_shows_recovery_codes_once(): void
    {
        $user = $this->systemUser('admin', [], ['two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
        $this->password($user)->assertRedirect($this->panel('two-factor/setup'));
        $this->get($this->panel('two-factor'))->assertRedirect($this->panel('two-factor/setup'));

        $page = $this->get($this->panel('two-factor/setup'))->assertOk();
        $secret = $user->fresh()->two_factor_secret;
        $page->assertSee(implode(' ', str_split($secret, 4)));
        $this->assertStringNotContainsString($secret, (string) \DB::connection('platform')->table('platform_users')->where('id', $user->id)->value('two_factor_secret'), 'encrypted');

        $this->post($this->panel('two-factor/setup'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertTrue(Auth::guard('platform')->guest());

        $this->post($this->panel('two-factor/setup'), ['code' => Totp::code($secret, intdiv(now()->timestamp, 30))])->assertRedirect($this->panel('account'));
        $html = $this->get($this->panel('account'))->assertOk()->getContent();
        preg_match_all('/<code>([a-z0-9]{5}-[a-z0-9]{5})<\/code>/', $html, $codes);
        $this->assertCount(8, $codes[1]);
        $this->assertStringNotContainsString($codes[1][0], $this->get($this->panel('account'))->getContent());

        // A recovery code opens the panel when the phone is lost, once.
        foreach ([true, false] as $works) {
            $this->post($this->panel('logout'));
            $this->password($user);
            $this->post($this->panel('two-factor'), ['code' => strtoupper($codes[1][3])]);
            $this->assertSame($works, Auth::guard('platform')->check());
        }
        // Setting it up again is not possible with only the password.
        $this->get($this->panel('two-factor/setup'))->assertRedirect($this->panel('two-factor'));
    }

    public function test_switching_an_account_off_or_a_new_password_ends_the_session_at_once(): void
    {
        $user = $this->systemUser();
        $this->onPanel($user)->get($this->panel(''))->assertOk();

        $user->forceFill(['password' => 'another-password'])->save();
        $this->freshUser($user)->get($this->panel(''))->assertRedirect($this->panel('login'));

        $this->onPanel($user->fresh())->get($this->panel(''))->assertOk();
        $user->forceFill(['is_active' => false])->save();
        $this->freshUser($user)->get($this->panel(''))->assertRedirect($this->panel('login'));
    }

    public function test_changing_your_own_password_needs_the_old_one_and_keeps_you_logged_in(): void
    {
        $user = $this->systemUser();
        $this->onPanel($user)->put($this->panel('account/password'), ['current_password' => 'wrong', 'password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret'])
            ->assertSessionHasErrors('current_password');
        $this->put($this->panel('account/password'), ['current_password' => 'system-secret', 'password' => 'brand-new-secret', 'password_confirmation' => 'brand-new-secret'])
            ->assertSessionHasNoErrors();
        $this->freshUser($user)->get($this->panel(''))->assertOk();
    }

    public function test_a_store_owner_never_gets_in(): void
    {
        $owner = $this->onStore('a', fn () => $this->owner());

        $this->actingAsAt('a', $owner)->get($this->panel(''))->assertRedirect($this->panel('login'));
        $this->post($this->panel('login'), ['email' => $owner->email, 'password' => 'secret-pass'])->assertSessionHasErrors();
        $this->assertTrue(Auth::guard('platform')->guest());
    }

    public function test_wrong_codes_are_in_the_log(): void
    {
        $user = $this->systemUser();
        $this->password($user);
        $this->post($this->panel('two-factor'), ['code' => '000000'])->assertSessionHasErrors('code');
        $line = \App\Models\Platform\ActivityLog::where('action', 'system.code_failed')->sole();
        $this->assertSame([$user->email, 'guest'], [$line->subject, $line->actor_type]);
        $this->assertNull($line->new_values, 'the code itself is not kept');
    }

    private function password(PlatformUser $user)
    {
        return $this->post($this->panel('login'), ['email' => strtoupper($user->email), 'password' => 'system-secret']);
    }

    private function code(PlatformUser $user): string
    {
        return Totp::code($user->fresh()->two_factor_secret, intdiv(now()->timestamp, 30));
    }

    /** The next request reads the account from the database again, as in real life. */
    private function freshUser(PlatformUser $user): static
    {
        Auth::guard('platform')->setUser($user->fresh());

        return $this;
    }
}
