<?php

namespace App\Console\Commands\Platform;

use App\Models\StoreSetting;
use Dotenv\Dotenv;
use Illuminate\Console\Command;

/**
 * One-time move of per-store values from .env into the current store's
 * store_settings, for the store that was running before the platform
 * (Eco Earth BD):  php artisan merchants:run "store-settings:import-env" --merchant=ecoearth
 *
 * Reads the .env file itself (config may be cached). Never overwrites a value
 * the store has already saved.
 */
class ImportEnvSettings extends Command
{
    protected $signature = 'store-settings:import-env {--env-file= : Path of the .env file (default: the project .env)}';

    protected $description = 'Copy mail and Pathao webhook settings from .env into the current store\'s settings';

    private const MAP = [
        'MAIL_MAILER' => 'mail_mailer',
        'MAIL_HOST' => 'mail_host',
        'MAIL_PORT' => 'mail_port',
        'MAIL_USERNAME' => 'mail_username',
        'MAIL_PASSWORD' => 'mail_password',
        'MAIL_ENCRYPTION' => 'mail_encryption',
        'MAIL_FROM_ADDRESS' => 'mail_from_address',
        'MAIL_FROM_NAME' => 'mail_from_name',
        'PATHAO_WEBHOOK_INTEGRATION_SECRET' => 'pathao_webhook_secret',
    ];

    public function handle(): int
    {
        $file = $this->option('env-file') ?: base_path('.env');
        if (! is_file($file)) {
            $this->error("No .env file at {$file}");

            return self::FAILURE;
        }

        $env = Dotenv::parse((string) file_get_contents($file));
        $copied = 0;
        $kept = 0;
        foreach (self::MAP as $envKey => $settingKey) {
            $value = trim((string) ($env[$envKey] ?? ''));
            if ($value === '') {
                continue;
            }
            if (filled(StoreSetting::get($settingKey))) {
                $kept++;

                continue;
            }
            StoreSetting::put($settingKey, $value);
            $copied++;
        }

        $this->info("Copied {$copied} setting(s); kept {$kept} already saved.");

        return self::SUCCESS;
    }
}
