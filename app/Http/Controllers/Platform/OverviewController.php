<?php

namespace App\Http\Controllers\Platform;

use App\Platform\Overview;

/** First page. Everybody opens it; each part needs its own permission. */
class OverviewController extends PanelController
{
    public function __invoke(Overview $overview)
    {
        $stores = $this->me()->allows('platform.merchants.view');
        $payments = $this->me()->allows('platform.payments.view');

        return view('platform.overview', [
            'counts' => $stores ? $overview->counts() : null,
            'endingSoon' => $stores ? $overview->endingSoon() : null,
            'income' => $payments ? $overview->income() : null,
            'waiting' => $payments ? $overview->waitingPayments() : 0,
            'labels' => StoreController::FILTERS,
            'backups' => $this->me()->isAdmin() ? rescue(fn () => $overview->backups()) : null, // read from a store's database
        ]);
    }
}
