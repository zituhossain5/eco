<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\Merchant;
use App\Platform\SupportSession;
use Illuminate\Http\Request;

/** "Log in as merchant": makes the one-time link and goes there. */
class StoreSupportController extends PanelController
{
    public function __invoke(Request $request, Merchant $merchant, SupportSession $support)
    {
        $reason = $request->validate(['reason' => 'required|string|max:500'])['reason'];

        return redirect()->away($this->guarded(fn () => $support->link($merchant, $this->me(), $reason)));
    }
}
