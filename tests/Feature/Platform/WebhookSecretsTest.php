<?php

namespace Tests\Feature\Platform;

use App\Http\Controllers\Admin\PathaoWebhookController;
use App\Http\Controllers\Admin\RedXWebhookController;
use App\Models\Platform\Merchant;
use App\Platform\MerchantContext;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

/**
 * The RedX token and the Pathao signature are derived from APP_KEY, which every store shares.
 * Each store must get its own value, or one store's admin could post courier updates to
 * another store's orders. A store moved in from before the platform keeps the value already
 * registered with RedX and Pathao.
 */
class WebhookSecretsTest extends TestCase
{
    use UsesTwoStores;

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

    private function legacySecret(string $name): string
    {
        return substr(hash_hmac('sha256', $name, (string) config('app.key')), 0, 40);
    }

    public function test_each_store_gets_its_own_webhook_secrets(): void
    {
        $redxA = $this->onStore('a', fn () => RedXWebhookController::secret());
        $redxB = $this->onStore('b', fn () => RedXWebhookController::secret());
        $pathaoA = $this->onStore('a', fn () => PathaoWebhookController::secret());
        $pathaoB = $this->onStore('b', fn () => PathaoWebhookController::secret());

        $this->assertNotSame($redxA, $redxB);
        $this->assertNotSame($pathaoA, $pathaoB);
        $this->assertSame(40, strlen($redxB));
    }

    public function test_another_stores_token_is_refused(): void
    {
        $tokenA = $this->onStore('a', fn () => RedXWebhookController::secret());
        $signatureA = $this->onStore('a', fn () => PathaoWebhookController::secret());

        $this->postJson('http://b.saas.test/api/redx/webhook?token='.$tokenA, ['tracking_number' => 'X1', 'status' => 'delivered'])
            ->assertStatus(401);
        $this->postJson('http://b.saas.test/api/pathao/webhook', ['event' => 'webhook_integration'], ['X-PATHAO-Signature' => $signatureA])
            ->assertStatus(401);

        $signatureB = $this->onStore('b', fn () => PathaoWebhookController::secret());
        $this->postJson('http://b.saas.test/api/pathao/webhook', ['event' => 'webhook_integration'], ['X-PATHAO-Signature' => $signatureB])
            ->assertStatus(202);
    }

    public function test_store_from_before_the_platform_keeps_its_registered_secrets(): void
    {
        $legacy = Merchant::create(['name' => 'Legacy', 'slug' => 'legacy', 'db_database' => config('database.connections.mysql.database'), 'storage_key' => null]);
        $context = $this->app->make(MerchantContext::class);
        $context->activate($legacy);

        $this->assertSame($this->legacySecret('redx-webhook'), RedXWebhookController::secret());
        $this->assertSame($this->legacySecret('pathao-webhook'), PathaoWebhookController::secret());

        $context->forget();
        config(['platform.enabled' => false]);
        $this->assertSame($this->legacySecret('redx-webhook'), RedXWebhookController::secret(), 'platform off: unchanged');
    }
}
