<?php

namespace Tests\Feature\Platform;

use App\Services\SitemapService;
use Tests\Concerns\UsesTwoStores;
use Tests\TestCase;

class SitemapRobotsTest extends TestCase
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

    public function test_sitemap_is_per_store(): void
    {
        $this->onStore('a', fn () => $this->makeProduct('Alpha Tea', 'alpha-tea', 'A-1'));
        $this->onStore('b', fn () => $this->makeProduct('Beta Tea', 'beta-tea', 'B-1'));
        $this->onStore('a', fn () => app(SitemapService::class)->generate());
        $this->onStore('b', fn () => app(SitemapService::class)->generate());

        $response = $this->get('http://b.saas.test/sitemap.xml')->assertOk();
        $b = file_get_contents($response->baseResponse->getFile()->getPathname());

        $this->assertStringContainsString('https://b.saas.test/product/beta-tea', $b);
        $this->assertStringNotContainsString('alpha-tea', $b);
        $this->assertStringNotContainsString('a.saas.test', $b);
        $this->assertFileExists(storage_path("app/sitemaps/{$this->storeB->id}.xml"));
    }

    public function test_sitemap_generate_command_writes_the_store_sitemap(): void
    {
        $this->onStore('b', fn () => $this->makeProduct('Beta Tea', 'beta-tea', 'B-1'));

        $this->onStore('b', fn () => $this->artisan('sitemap:generate')->assertExitCode(0));

        $this->assertStringContainsString('https://b.saas.test/product/beta-tea', file_get_contents(storage_path("app/sitemaps/{$this->storeB->id}.xml")));
    }

    public function test_store_without_sitemap_gets_404_not_another_stores_file(): void
    {
        $this->onStore('a', fn () => $this->makeProduct('Alpha Tea', 'alpha-tea', 'A-1'));
        $this->onStore('a', fn () => app(SitemapService::class)->generate());

        $this->get('http://b.saas.test/sitemap.xml')->assertNotFound();
    }

    public function test_robots_points_at_own_sitemap(): void
    {
        $response = $this->get('http://a.saas.test/robots.txt')->assertOk();
        $body = $response->getContent();

        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
        $this->assertStringContainsString("Disallow: /admin/\n", $body);
        $this->assertStringContainsString('Sitemap: http://a.saas.test/sitemap.xml', $body);
        $this->assertStringNotContainsString('bilaighor', $body);
    }
}
