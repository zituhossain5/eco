<?php

namespace App\Console\Commands\Platform;

use App\Models\Platform\PlatformUser;
use App\Platform\Activity;
use App\Platform\Invitations;
use App\Platform\PanelLogin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The way back in when no system admin can help in the panel: prints a one-time link to choose
 * a new password.
 *
 *   platform:user-link you@example.com
 *   platform:user-link you@example.com --reset-2fa     the phone with the codes is lost too
 */
class PlatformUserLink extends Command
{
    protected $signature = 'platform:user-link
        {email : Login email of the system account}
        {--reset-2fa : Also set up the second login step again}';

    protected $description = 'Make a one-time password link for a system account';

    public function handle(Invitations $invitations, PanelLogin $login, Activity $activity): int
    {
        $user = PlatformUser::where('email', strtolower(trim((string) $this->argument('email'))))->first();
        if (! $user) {
            $this->error("No system account with the email {$this->argument('email')}.");

            return self::FAILURE;
        }

        $url = DB::connection('platform')->transaction(function () use ($user, $invitations, $login, $activity) {
            if ($this->option('reset-2fa')) {
                $login->resetTwoFactor($user);
                $activity->record('system.two_factor_reset', null, $user->email);
            }
            $activity->record('system.link_sent', null, $user->email);

            return $invitations->forSystemUser($user);
        });
        $this->info('Open this link within '.Invitations::HOURS.' hours. It works once:');
        $this->line($url);

        return self::SUCCESS;
    }
}
