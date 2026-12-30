<?php

namespace App\Http\Middleware;

use App\Platform\MerchantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The system admin panel exists only on its own address (IdentifyMerchant); elsewhere it is a 404. */
class PanelHost
{
    public function __construct(private readonly MerchantContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->context->isPanel(), 404);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Frame-Options', 'DENY');
        // Invitation links must not travel to other sites.
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }
}
