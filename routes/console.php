<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\CronJobSetting;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks (Laravel 12)
|--------------------------------------------------------------------------
| In Laravel 11/12 the legacy App\Console\Kernel::schedule() is no longer
| invoked, so the schedule MUST be defined here (bootstrap/app.php wires this
| file as `commands:`). This is what makes `php artisan schedule:run` — driven
| by a once-per-minute server cron — actually fire the courier sync.
|
| Frequency / enable / limit are read live from the admin Cron Job panel
| (cron_job_settings), so changing them there needs no code change.
*/
try {
    $courierCron = CronJobSetting::forKey('courier_status_sync');
} catch (\Throwable $e) {
    // Table may not exist yet (fresh install / mid-migration) — fall back to defaults.
    $courierCron = null;
}

// Multi-store platform: per-store jobs run once for each store (merchants:run), on that store's
// database and settings; "--open" leaves out locked stores (their shop is closed). The courier frequency below still comes from the .env database's
// cron_job_settings for every store; backups stay on the .env database (Eco Earth BD) for now.
$perStore = fn (string $command, string $options = ''): string => config('platform.enabled') ? 'merchants:run "'.$command.'"'.$options : $command;

// Daily sitemap rebuild; model saves also rebuild it (App\Observers\SitemapObserver).
Schedule::command($perStore('sitemap:generate', ' --open'))->dailyAt('03:15')->withoutOverlapping();

// Subscription reminders to store owners; each one is sent once, so running hourly only retries.
if (config('platform.enabled')) {
    Schedule::command('subscriptions:remind')->hourly()->between('9:00', '21:00')
        ->timezone(config('platform.timezone'))->withoutOverlapping(30);
}

if (config('backups.drive.enabled')) {
    Schedule::command('backup:database-to-drive')
        ->dailyAt(config('backups.daily_time', '02:00'))
        ->timezone(config('backups.timezone', 'Asia/Dhaka'))
        ->withoutOverlapping(30);
}

Artisan::command('backup:prune-local', function () {
    $removed = app(\App\Services\DatabaseBackupService::class)->pruneStaleDriveFiles();
    $this->info("Removed {$removed} stale private backup file(s).");
})->purpose('Remove old temporary database backups and credentials');

Schedule::command('backup:prune-local')->hourly()->withoutOverlapping();

// Courier tracking: drop raw webhook/API payloads after the retention period (events stay).
Schedule::command($perStore('courier:prune-payloads'))->dailyAt('03:45')->withoutOverlapping();

$courierEnabled = $courierCron ? (bool) $courierCron->is_enabled          : true;
$courierFreq    = $courierCron ? (int) $courierCron->frequency_minutes    : 10;
$courierLimit   = $courierCron ? (int) $courierCron->order_limit           : 50;

if ($courierEnabled) {
    $job = Schedule::command($perStore("courier:check-status --limit={$courierLimit}"))
        ->withoutOverlapping()   // never run two batches at once
        ->runInBackground();

    match (true) {
        $courierFreq <= 1  => $job->everyMinute(),
        $courierFreq <= 2  => $job->everyTwoMinutes(),
        $courierFreq <= 5  => $job->everyFiveMinutes(),
        $courierFreq <= 10 => $job->everyTenMinutes(),
        $courierFreq <= 15 => $job->everyFifteenMinutes(),
        $courierFreq <= 30 => $job->everyThirtyMinutes(),
        $courierFreq <= 60 => $job->hourly(),
        default            => $job->everyTwoHours(),
    };
}
