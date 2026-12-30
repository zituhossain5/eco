<?php

namespace App\Console\Commands\Platform;

use App\Services\SitemapService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Proof that a move lost nothing: --save writes down how many rows, how much money and which public
 * addresses a store has; --compare says what is different now. It only reads the database.
 *
 *   php artisan store:snapshot --save=storage/app/before.json
 *   php artisan merchants:run "store:snapshot --compare=storage/app/before.json" --merchant=ecoearth
 */
class StoreSnapshot extends Command
{
    /** Tables that the move, or simply using the site, changes. */
    private const NOT_COUNTED = [
        'migrations', 'store_settings', 'permissions', 'roles', 'role_has_permissions', 'model_has_permissions', 'model_has_roles',
        'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'personal_access_tokens', 'password_reset_tokens', 'password_resets',
    ];

    protected $signature = 'store:snapshot
        {--save= : Write the numbers to this file}
        {--compare= : Compare with the numbers in this file}';

    protected $description = 'Write down, or compare, the row counts, order totals and public addresses of a store (reads only)';

    public function handle(SitemapService $sitemap): int
    {
        $before = null;
        if ($file = $this->option('compare')) {
            $before = File::exists($file) ? json_decode(File::get($file), true) : null;
            if (! is_array($before)) {
                $this->error("The file {$file} was not found or cannot be read.");

                return self::FAILURE;
            }
        }

        $now = $this->addresses($sitemap) + ['rows' => $this->rows(), 'orders' => $this->orders()];
        $this->line(sprintf('%s: %d tables, %d products, %d orders, %d customers, %d public addresses, %d pictures.', $now['site'], count($now['rows']),
            $now['rows']['products'] ?? 0, $now['rows']['orders'] ?? 0, $now['rows']['customers'] ?? 0, count($now['addresses']), count($now['pictures'])));

        if ($file = $this->option('save')) {
            File::ensureDirectoryExists(dirname($file));
            File::put($file, json_encode($now, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $this->info("Saved in {$file}.");
        }

        return $before === null ? self::SUCCESS : $this->compare($before, $now);
    }

    private function compare(array $before, array $now): int
    {
        $different = [];
        if ($before['site'] !== $now['site']) {
            $different[] = "main address: {$before['site']} → {$now['site']}";
        }
        foreach (['rows', 'orders'] as $part) {
            foreach ($before[$part] + $now[$part] as $name => $value) {
                $old = $before[$part][$name] ?? 'none';
                $new = $now[$part][$name] ?? 'none';
                // A table that the new code adds is not a loss.
                if ($old !== $new && ! ($part === 'rows' && $old === 'none')) {
                    $different[] = "{$name}: {$old} → {$new}";
                }
            }
        }
        foreach (['addresses', 'pictures'] as $part) {
            foreach (array_diff($before[$part], $now[$part]) as $address) {
                $different[] = "gone: {$address}";
            }
            foreach (array_diff($now[$part], $before[$part]) as $address) {
                $different[] = "new: {$address}";
            }
        }

        if ($different === []) {
            $this->info('Nothing is different.');

            return self::SUCCESS;
        }
        $this->error(count($different).' differences:');
        foreach ($different as $line) {
            $this->line('  '.$line);
        }

        return self::FAILURE;
    }

    /** @return array<string, int> table => rows */
    private function rows(): array
    {
        $rows = [];
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $table) {
            $name = (string) current((array) $table);
            if (! in_array($name, self::NOT_COUNTED, true)) {
                $rows[$name] = DB::table($name)->count();
            }
        }

        return $rows;
    }

    /** @return array<string, string> money per order status, and all payments together */
    private function orders(): array
    {
        $orders = [];
        foreach (DB::table('orders')->selectRaw('order_status, COUNT(*) AS n, SUM(amount) AS amount, SUM(paid_amount) AS paid')->groupBy('order_status')->orderBy('order_status')->get() as $row) {
            $orders["status {$row->order_status}"] = sprintf('%d orders, amount %.2f, paid %.2f', $row->n, $row->amount, $row->paid);
        }
        $orders['payments'] = sprintf('%.2f', DB::table('payments')->sum('amount'));

        return $orders;
    }

    /** The public addresses and pictures the store tells Google about, without the site name. */
    private function addresses(SitemapService $sitemap): array
    {
        $file = storage_path('framework/snapshot-'.bin2hex(random_bytes(6)).'.xml');
        try {
            $sitemap->generate($file);
            $xml = simplexml_load_file($file);
        } finally {
            File::delete($file);
        }
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->registerXPathNamespace('i', 'http://www.google.com/schemas/sitemap-image/1.1');
        $all = array_map('strval', $xml->xpath('//s:url/s:loc'));
        $path = fn (string $url) => '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');

        return [
            'site' => parse_url($all[0], PHP_URL_SCHEME).'://'.parse_url($all[0], PHP_URL_HOST),
            'addresses' => array_values(array_unique(array_map($path, $all))),
            'pictures' => array_values(array_unique(array_map(fn ($picture) => $path((string) $picture), $xml->xpath('//i:image/i:loc')))),
        ];
    }
}
