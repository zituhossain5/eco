<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Platform\Platform;
use App\Platform\SupportSession;
use Illuminate\Http\Request;

/** The store's side of "Log in as merchant" (App\Platform\SupportSession). */
class SupportLoginController extends Controller
{
    public function __construct(private readonly SupportSession $support)
    {
    }

    public function enter(Request $request, string $token)
    {
        abort_unless($this->support->start($request, $token), 404);

        return redirect()->route('admin.dashboard')->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    /** Back to the page of this store on the system admin panel. */
    public function leave(Request $request)
    {
        $visit = $this->support->current() || $this->support->isOver($request) ? $this->support->leave($request) : null;

        return $visit
            ? redirect()->away(Platform::url((string) Platform::panelHost(), "/system/stores/{$visit->merchant_id}"))
            : redirect()->route('login');
    }
}
