<?php

namespace Tests\Feature\Platform;

use App\Models\PaymentGateway;
use App\Models\StoreSetting;
use App\Platform\Platform;
use App\Services\BdCourierService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/**
 * Settings that used to be written into the shared .env file now live in each
 * store's own database; with the platform on, nothing per-store comes from .env.
 */
class StoreSettingsTest extends TestCase
{
    use UsesTwoStores;

    private array $mailForm = [
        'MAIL_MAILER' => 'smtp', 'MAIL_HOST' => 'smtp.a.test', 'MAIL_PORT' => '587', 'MAIL_USERNAME' => 'shop-a',
        'MAIL_PASSWORD' => 'mail-secret-a', 'MAIL_ENCRYPTION' => 'tls', 'MAIL_FROM_ADDRESS' => 'hello@a.test', 'MAIL_FROM_NAME' => 'Store A',
    ];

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

    private function adminA()
    {
        return $this->onStore('a', fn () => $this->makeAdmin('admin@a.test'));
    }

    public function test_email_settings_save_to_database_not_env_file(): void
    {
        $envBefore = hash_file('sha256', base_path('.env'));

        $this->actingAsAt('a', $this->adminA())
            ->post('http://a.saas.test'.route('email_setting.update', [], false), $this->mailForm)
            ->assertRedirect();

        $this->assertSame($envBefore, hash_file('sha256', base_path('.env')), '.env must not be written');
        $this->onStore('a', function () {
            $this->assertSame('smtp.a.test', StoreSetting::get('mail_host'));
            $this->assertSame('mail-secret-a', StoreSetting::get('mail_password'));
            $raw = DB::table('store_settings')->where('key', 'mail_password')->value('value');
            $this->assertNotSame('mail-secret-a', $raw);
            $this->assertSame('mail-secret-a', Crypt::decryptString($raw));
        });
        $this->assertNull($this->onStore('b', fn () => StoreSetting::get('mail_host')), 'store B is untouched');
    }

    public function test_blank_mail_password_keeps_the_saved_one_and_is_never_shown(): void
    {
        $admin = $this->adminA();
        $this->onStore('a', fn () => StoreSetting::put('mail_password', 'mail-secret-a'));

        $page = $this->actingAsAt('a', $admin)->get('http://a.saas.test'.route('email_setting', [], false))->assertOk()->getContent();
        $this->assertStringNotContainsString('mail-secret-a', $page);

        $this->post('http://a.saas.test'.route('email_setting.update', [], false), ['MAIL_PASSWORD' => ''] + $this->mailForm)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('mail-secret-a', $this->onStore('a', fn () => StoreSetting::get('mail_password')));
    }

    public function test_mail_config_follows_the_store(): void
    {
        $this->onStore('a', function () {
            foreach (['mail_mailer' => 'smtp', 'mail_host' => 'smtp.a.test', 'mail_from_address' => 'hello@a.test'] as $key => $value) {
                StoreSetting::put($key, $value);
            }
        });

        $this->onStore('a', fn () => app('mail.manager'));
        $this->assertSame('smtp.a.test', config('mail.mailers.smtp.host'));
        $this->assertSame('hello@a.test', config('mail.from.address'));

        $this->onStore('b', fn () => app('mail.manager'));
        $this->assertNotSame('smtp.a.test', config('mail.mailers.smtp.host'));
        $this->assertSame('log', config('mail.default'), 'a store without mail settings logs mail instead of using .env');
    }

    public function test_disabled_platform_still_uses_env_mail_when_unset(): void
    {
        $this->app->make(\App\Platform\MerchantContext::class)->forget();
        config(['platform.enabled' => false]);
        $envHost = config('mail.mailers.smtp.host');
        $envDefault = config('mail.default');

        app('mail.manager');

        $this->assertSame($envHost, config('mail.mailers.smtp.host'));
        $this->assertSame($envDefault, config('mail.default'));
    }

    public function test_disabled_platform_prefers_saved_setting_over_env(): void
    {
        $this->app->make(\App\Platform\MerchantContext::class)->forget();
        config(['platform.enabled' => false]);
        StoreSetting::put('mail_host', 'smtp.saved.test');

        app('mail.manager');

        $this->assertSame('smtp.saved.test', config('mail.mailers.smtp.host'));
    }

    public function test_uddoktapay_reads_gateway_row(): void
    {
        config(['services.uddoktapay' => ['api_key' => 'ENV-KEY', 'api_url' => 'https://env.example']]);
        $this->onStore('a', fn () => PaymentGateway::create(['type' => 'uddoktapay', 'app_key' => 'ROW-KEY', 'base_url' => 'https://row.example', 'status' => 1]));

        $this->assertSame(['ROW-KEY', 'https://row.example'], $this->onStore('a', fn () => PaymentGateway::uddoktaPayCredentials()));
        $this->assertSame([null, null], $this->onStore('b', fn () => PaymentGateway::uddoktaPayCredentials()), 'no fallback to .env for another store');
    }

    public function test_env_fallback_off_when_enabled(): void
    {
        config(['services.bdcourier.api_key' => 'ENV-BDC']);

        $this->assertNull(Platform::envFallback('x'));
        $this->assertNull($this->onStore('b', fn () => BdCourierService::resolveApiKey()));

        $this->app->make(\App\Platform\MerchantContext::class)->forget();
        config(['platform.enabled' => false]);
        $this->assertSame('x', Platform::envFallback('x'));
        $this->assertSame('ENV-BDC', BdCourierService::resolveApiKey());
    }

    public function test_import_env_copies_mail_settings_without_overwriting(): void
    {
        $file = storage_path('framework/testing/import.env');
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, "MAIL_HOST=smtp.env.test\nMAIL_PASSWORD=\"env secret\"\nMAIL_FROM_ADDRESS=env@shop.test\nPATHAO_WEBHOOK_INTEGRATION_SECRET=pathao-env\n");
        $this->onStore('a', fn () => StoreSetting::put('mail_from_address', 'kept@a.test'));

        $this->onStore('a', fn () => $this->artisan('store-settings:import-env', ['--env-file' => $file])->assertExitCode(0));

        $this->onStore('a', function () {
            $this->assertSame('smtp.env.test', StoreSetting::get('mail_host'));
            $this->assertSame('env secret', StoreSetting::get('mail_password'));
            $this->assertSame('kept@a.test', StoreSetting::get('mail_from_address'), 'existing values are not overwritten');
            $this->assertSame('pathao-env', StoreSetting::get('pathao_webhook_secret'));
        });
        @unlink($file);
    }

    public function test_pathao_webhook_secret_comes_from_store_setting_when_enabled(): void
    {
        config(['courier_tracking.pathao_integration_header' => 'env-pathao']);
        $this->onStore('a', fn () => StoreSetting::put('pathao_webhook_secret', 'pathao-a'));

        $this->assertSame('pathao-a', $this->onStore('a', fn () => StoreSetting::pathaoWebhookSecret()));
        // The integration header is Pathao's fixed value, the same for every merchant: a store
        // without its own setting still sends it back, or Pathao's integration test fails.
        $this->assertSame('env-pathao', $this->onStore('b', fn () => StoreSetting::pathaoWebhookSecret()));
    }
}
