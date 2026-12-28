<?php

namespace Tests\Feature\Panel;

use App\Mail\PasswordLinkMail;
use App\Models\Platform\ActivityLog;
use App\Models\Platform\Invitation;
use App\Models\Platform\PlatformUser;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

/** System accounts, only for system admins. */
class SystemStaffTest extends TestCase
{
    use UsesPanel, UsesPlatformDatabase;

    private PlatformUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPanel();
        Mail::fake();
        config(['mail.mailers.platform.host' => 'smtp.example.test']);
        $this->admin = $this->systemUser();
    }

    protected function tearDown(): void
    {
        $this->tearDownPanel();
        parent::tearDown();
    }

    public function test_an_account_is_made_with_a_link_and_a_tick_list(): void
    {
        $this->onPanel($this->admin)->get($this->panel('staff/create'))->assertOk()->assertSee('View payments')->assertDontSee('Create and edit system accounts');
        $this->post($this->panel('staff'), ['name' => 'Rina', 'email' => 'Rina@System.test', 'role' => 'staff', 'permissions' => ['platform.payments.view']])
            ->assertSessionHasNoErrors()->assertSessionHas('link');
        $user = PlatformUser::where('email', 'rina@system.test')->sole();
        $this->assertSame([null, 'staff', ['platform.payments.view'], true], [$user->password, $user->role, $user->permissions, $user->is_active]);
        $this->assertSame($user->id, Invitation::sole()->platform_user_id);
        Mail::assertSent(PasswordLinkMail::class);

        $this->post($this->panel('staff'), ['name' => 'Again', 'email' => 'rina@system.test', 'role' => 'staff'])->assertSessionHasErrors('email');
        $this->post($this->panel('staff'), ['name' => 'X', 'email' => 'x@system.test', 'role' => 'staff', 'permissions' => ['platform.staff.manage']])->assertSessionHasErrors('permissions.0');
        $this->post($this->panel('staff'), ['name' => 'X', 'email' => 'x@system.test', 'role' => 'boss'])->assertSessionHasErrors('role');
    }

    public function test_changes_count_at_once_and_are_logged(): void
    {
        $staff = $this->systemUser('staff', ['platform.payments.view']);
        $this->onPanel($this->admin)->put($this->panel("staff/{$staff->id}"), ['name' => 'New name', 'email' => $staff->email, 'role' => 'staff', 'is_active' => 1, 'permissions' => ['platform.logs.view']])
            ->assertSessionHasNoErrors();
        $log = ActivityLog::orderByDesc('id')->first();
        $this->assertSame(['system.updated', $staff->email, ['platform.payments.view'], ['platform.logs.view']], [$log->action, $log->subject, $log->old_values['permissions'], $log->new_values['permissions']]);

        $this->onPanel($staff->fresh())->get($this->panel('payments'))->assertForbidden();
        $this->get($this->panel('log'))->assertOk();
    }

    public function test_nobody_locks_themselves_or_everybody_out(): void
    {
        $second = $this->systemUser();
        $form = ['name' => 'Me', 'email' => $this->admin->email, 'role' => 'admin', 'is_active' => 1];
        $this->onPanel($this->admin);
        $this->put($this->panel("staff/{$this->admin->id}"), ['is_active' => 0] + $form)->assertSessionHasErrors();
        $this->put($this->panel("staff/{$this->admin->id}"), ['role' => 'staff'] + $form)->assertSessionHasErrors();
        $this->put($this->panel("staff/{$second->id}"), ['name' => 'B', 'email' => $second->email, 'role' => 'staff', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['admin', true], [$this->admin->fresh()->role, $this->admin->fresh()->is_active]);
    }

    public function test_the_last_active_admin_stays(): void
    {
        // Somebody else switched this admin off a moment ago, but their page is still open.
        $second = $this->systemUser();
        $accounts = app(\App\Platform\SystemAccounts::class);
        $accounts->update($second, ['is_active' => false], $this->admin);
        $this->expectException(\App\Platform\PlatformProblem::class);
        $accounts->update($this->admin, ['is_active' => false], $second);
    }

    public function test_a_lost_phone_and_a_lost_password(): void
    {
        $staff = $this->systemUser('staff');
        $this->onPanel($this->admin);
        $this->post($this->panel("staff/{$staff->id}/reset-two-factor"))->assertSessionHasNoErrors();
        $this->assertFalse($staff->fresh()->hasTwoFactor());
        $this->post($this->panel("staff/{$staff->id}/link"))->assertSessionHas('link');
        $this->assertSame(['system.two_factor_reset', 'system.link_sent'], ActivityLog::orderBy('id')->pluck('action')->all());
        // Your own second step is not reset from an open page.
        $this->post($this->panel("staff/{$this->admin->id}/reset-two-factor"))->assertSessionHasErrors();
    }
}
