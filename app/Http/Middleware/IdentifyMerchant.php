<?php

namespace App\Http\Middleware;

use App\Models\Platform\MerchantDomain;
use App\Platform\MerchantContext;
use App\Platform\Platform;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Multi-store platform: finds the store from the request's domain and points the
 * app at it (MerchantContext). Runs before sessions, cookies and routing.
 *
 * Off (config platform.enabled = false): does nothing; the .env store answers.
 * On: admin.<platform domain> is the system admin panel and answers only /system.
 * Unknown domains, the bare platform domain and other reserved subdomains get a
 * plain 404, and a platform database failure a plain 503. Neither ever falls
 * back to the .env database.
 */
class IdentifyMerchant
{
    public function __construct(private MerchantContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('platform.enabled')) {
            return $next($request);
        }

        $host = MerchantDomain::normalizeHost($request->getHost());
        if ($host === Platform::panelHost()) {
            if ($request->path() === '/') {
                return new RedirectResponse($request->getSchemeAndHttpHost().'/system');
            }
            if (! $request->is('system', 'system/*')) {
                return $this->plain('Not found.', 404);
            }
            $this->context->activatePanel($request);

            return $next($request);
        }
        if ($this->isPlatformHost($host)) {
            return $this->plain('Not found.', 404);
        }

        try {
            $domain = MerchantDomain::with('merchant')->where('host', $host)->first();
        } catch (Throwable $e) {
            report($e);

            return $this->plain('This site is temporarily unavailable. Please try again shortly.', 503, ['Retry-After' => '60']);
        }

        if (! $domain || ! $domain->merchant) {
            return $this->plain('Not found.', 404);
        }

        $this->context->activate($domain->merchant, $request);

        return $next($request);
    }

    private function isPlatformHost(string $host): bool
    {
        $platform = (string) config('platform.domain');
        if ($platform === '') {
            return false;
        }
        if ($host === $platform) {
            return true;
        }
        foreach (config('platform.reserved_subdomains', []) as $reserved) {
            if ($host === "{$reserved}.{$platform}") {
                return true;
            }
        }

        return false;
    }

    private function plain(string $text, int $status, array $headers = []): Response
    {
        return response($text, $status, $headers + ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
