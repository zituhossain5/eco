<?php

namespace Tests\Feature\Panel;

use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\UsesPanel;
use Tests\Concerns\UsesPlatformDatabase;
use Tests\TestCase;

/** The way back in when the only system admin lost the password or the phone. */
class PlatformUserLinkTest extends TestCase
{
    use UsesPanel, UsesPlatformDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPanel();
    }

    protected function tearDown(): void
    {
        $this->tearDownPanel();
        parent::tearDown();
    }

    public function test_it_prints_a_link_and_resets_the_second_step_only_when_asked(): void
    {
        $user = $this->systemUser();
        $this->assertSame(0, Artisan::call('platform:user-link', ['email' => strtoupper($user->email)]));
        $this->assertMatchesRegularExpression('#http://admin\.saas\.test/system/invitation/[A-Za-z0-9]{48}#', $output = Artisan::output());
        $this->assertTrue($user->fresh()->hasTwoFactor());
        preg_match('#http://\S+#', $output, $link);
        $this->get($link[0])->assertOk();

        $this->assertSame(0, Artisan::call('platform:user-link', ['email' => $user->email, '--reset-2fa' => true]));
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->assertSame(1, Artisan::call('platform:user-link', ['email' => 'nobody@system.test']));
    }
}
