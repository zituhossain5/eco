<?php

namespace Tests\Feature\Platform;

use App\Models\Courierapi;
use App\Models\PaymentGateway;
use App\Models\SmsGateway;
use App\Platform\SecretColumns;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/**
 * Payment, SMS, courier and Facebook credentials are stored encrypted, never
 * printed back into a form, and a blank field on save keeps the stored value.
 */
class SecretsTest extends TestCase
{
    use UsesTwoStores;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoStores();
        $this->emptyGatewayTables();
    }

    protected function tearDown(): void
    {
        $this->emptyGatewayTables();
        $this->tearDownTwoStores();
        parent::tearDown();
    }

    /** These tables are MyISAM, so the test transaction does not undo writes to them. */
    private function emptyGatewayTables(): void
    {
        $this->onStore('a', function () {
            foreach (['courierapis', 'payment_gateways', 'sms_gateways'] as $table) {
                DB::table($table)->delete();
            }
        });
    }

    private function couriers(): array
    {
        return [
            'steadfast' => Courierapi::create(['type' => 'steadfast', 'api_key' => 'sf-key-plain', 'secret_key' => 'sf-secret-plain', 'token' => 'sf-webhook-plain', 'url' => 'https://portal.packzy.com/api/v1', 'status' => 1]),
            'pathao' => Courierapi::create(['type' => 'pathao', 'client_id' => '123', 'client_secret' => 'pathao-secret-plain', 'password' => 'pathao-pass-plain', 'status' => 0]),
            'redx' => Courierapi::create(['type' => 'redx', 'token' => 'redx-token-plain', 'url' => 'https://openapi.redx.com.bd/v1.0.0-beta', 'status' => 0]),
        ];
    }

    public function test_secret_is_encrypted_in_database_and_readable_through_model(): void
    {
        $this->onStore('a', function () {
            $steadfast = $this->couriers()['steadfast'];
            $raw = DB::table('courierapis')->where('id', $steadfast->id)->first();

            $this->assertNotSame('sf-key-plain', $raw->api_key);
            $this->assertSame('sf-key-plain', Crypt::decryptString($raw->api_key));
            $this->assertSame('sf-key-plain', $steadfast->fresh()->api_key);
            $this->assertSame('sf-webhook-plain', Courierapi::where('type', 'steadfast')->value('token'));
        });
    }

    public function test_encrypt_existing_is_idempotent_and_tolerates_mixed_rows(): void
    {
        $this->onStore('a', function () {
            $plainId = DB::table('sms_gateways')->insertGetId(['api_key' => 'sms-plain-1']);
            $encryptedId = DB::table('sms_gateways')->insertGetId(['api_key' => Crypt::encryptString('sms-plain-2')]);
            $emptyId = DB::table('sms_gateways')->insertGetId(['api_key' => '']);

            SecretColumns::encryptExisting(DB::connection());
            SecretColumns::encryptExisting(DB::connection());

            $this->assertSame('sms-plain-1', SmsGateway::find($plainId)->api_key);
            $this->assertSame('sms-plain-2', SmsGateway::find($encryptedId)->api_key);
            $this->assertSame('', DB::table('sms_gateways')->where('id', $emptyId)->value('api_key'), 'empty values stay empty');
        });
    }

    public function test_plain_text_secret_is_read_without_crashing(): void
    {
        $this->onStore('a', function () {
            $rows = [
                [Courierapi::class, 'courierapis', ['type' => 'steadfast'], 'api_key'],
                [PaymentGateway::class, 'payment_gateways', ['type' => 'bkash'], 'app_key'],
                [SmsGateway::class, 'sms_gateways', [], 'api_key'],
                [\App\Models\FacebookCapiSetting::class, 'facebook_capi_settings', [], 'access_token'],
                [\App\Models\FacebookPageSetting::class, 'facebook_page_settings', [], 'page_access_token'],
                [\App\Models\AdsAnalyticsSetting::class, 'ads_analytics_settings', ['platform' => 'tiktok'], 'access_token'],
            ];
            foreach ($rows as [$model, $table, $extra, $column]) {
                // e.g. pasted in through phpMyAdmin, or left by an interrupted encryption run
                $id = DB::table($table)->insertGetId($extra + [$column => 'typed-in-plain']);
                $this->assertSame('typed-in-plain', $model::find($id)->{$column}, $table);
            }
        });
    }

    public function test_blank_secret_field_keeps_stored_value(): void
    {
        $admin = $this->onStore('a', fn () => $this->makeAdmin('admin@a.test'));
        $steadfast = $this->onStore('a', fn () => $this->couriers()['steadfast']);

        $this->actingAsAt('a', $admin)
            ->post('http://a.saas.test'.route('courierapi.update', [], false), [
                'id' => $steadfast->id, 'api_key' => '', 'secret_key' => '', 'token' => '',
                'url' => 'portal.packzy.com/api/v1', 'status' => 1,
            ])->assertRedirect();

        $this->onStore('a', function () use ($steadfast) {
            $fresh = $steadfast->fresh();
            $this->assertSame('sf-key-plain', $fresh->api_key);
            $this->assertSame('sf-secret-plain', $fresh->secret_key);
            $this->assertSame('sf-webhook-plain', $fresh->token);
        });
    }

    public function test_new_value_replaces_stored_secret(): void
    {
        $admin = $this->onStore('a', fn () => $this->makeAdmin('admin@a.test'));
        $bkash = $this->onStore('a', fn () => PaymentGateway::create(['type' => 'bkash', 'username' => 'merchant', 'password' => 'old-pass', 'app_key' => 'old-key', 'app_secret' => 'old-secret', 'status' => 1]));

        $this->actingAsAt('a', $admin)
            ->post('http://a.saas.test'.route('paymentgeteway.update', [], false), [
                'id' => $bkash->id, 'username' => 'merchant', 'password' => 'new-pass', 'app_key' => '', 'app_secret' => '', 'status' => 1,
            ])->assertRedirect();

        $this->onStore('a', function () use ($bkash) {
            $fresh = $bkash->fresh();
            $this->assertSame('new-pass', $fresh->password);
            $this->assertSame('old-key', $fresh->app_key);
            $this->assertSame('old-secret', $fresh->app_secret);
        });
    }

    public function test_forms_never_print_secrets(): void
    {
        $admin = $this->onStore('a', function () {
            $this->couriers();
            foreach (['bkash', 'shurjopay', 'uddoktapay', 'aamarpay'] as $type) {
                PaymentGateway::create(['type' => $type, 'username' => 'merchant', 'password' => "{$type}-pass-plain", 'app_key' => "{$type}-key-plain", 'app_secret' => "{$type}-secret-plain", 'status' => 1]);
            }
            SmsGateway::create(['api_key' => 'sms-key-plain']);

            return $this->makeAdmin('admin@a.test');
        });

        $this->actingAsAt('a', $admin);
        $pages = [
            route('courierapi.manage', [], false),
            route('paymentgeteway.manage', [], false),
            route('smsgeteway.manage', [], false),
        ];
        foreach ($pages as $page) {
            $html = $this->get('http://a.saas.test'.$page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/[a-z]+-(key|secret|pass|token|webhook)-plain/', $html, $page);
            $this->assertStringContainsString('Saved — leave blank to keep', $html, $page);
        }
    }
}
