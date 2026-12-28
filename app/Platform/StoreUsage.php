<?php

namespace App\Platform;

use App\Models\Platform\Merchant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** How much a store uses the platform, counted in its own database. */
class StoreUsage
{
    public function __construct(private readonly MerchantContext $merchants, private readonly StoreAccounts $accounts)
    {
    }

    /** @return array{products: int, orders: int, orders_month: int, customers: int, staff: int, last_order: ?Carbon, megabytes: float} */
    public function of(Merchant $merchant): array
    {
        $db = DB::connection($this->merchants->connectionFor($merchant));
        $last = $db->table('orders')->max('created_at');

        return [
            'products' => $db->table('products')->count(),
            'orders' => $db->table('orders')->count(),
            'orders_month' => $db->table('orders')->where('created_at', '>=', now()->subDays(30))->count(),
            'customers' => $db->table('customers')->count(),
            'staff' => $this->accounts->all($merchant)->where('status', 1)->count(),
            'last_order' => $last ? Carbon::parse($last) : null,
            'megabytes' => round((float) $db->selectOne('SELECT SUM(DATA_LENGTH + INDEX_LENGTH) AS size FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->size / 1048576, 1),
        ];
    }
}
