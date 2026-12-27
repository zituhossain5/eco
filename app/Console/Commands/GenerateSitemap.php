<?php

namespace App\Console\Commands;

use App\Services\SitemapService;
use Illuminate\Console\Command;

class GenerateSitemap extends Command
{
    protected $signature = 'sitemap:generate';

    protected $description = 'Rebuild this store\'s sitemap.xml (served at /sitemap.xml) from the live products, categories, blogs and pages';

    public function handle(SitemapService $sitemap): int
    {
        $result = $sitemap->generate();

        $this->info("Sitemap written to {$result['path']} with {$result['urls']} URLs.");

        return self::SUCCESS;
    }
}
