<?php

namespace App\Platform;

use App\Models\Platform\Merchant;
use Illuminate\Support\Facades\DB;

/**
 * The one place that points the app at a store: its database connection, and
 * (from Task 3) its cache, sessions, private files, mail settings and URL.
 */
class MerchantContext
{
    /** Registers (or refreshes) the "store_<id>" connection for a merchant and returns its name. */
    public function connectionFor(Merchant $merchant): string
    {
        return $this->registerConnection('store_'.$merchant->getKey(), $merchant);
    }

    /**
     * A copy of the "mysql" connection aimed at the merchant's database. Server and
     * login come from the merchant row, else from config('platform.store_db').
     */
    public function registerConnection(string $name, Merchant $merchant): string
    {
        $defaults = config('platform.store_db');
        $ownLogin = filled($merchant->db_username);

        config(["database.connections.{$name}" => array_merge(config('database.connections.mysql'), [
            'url' => null,
            'host' => $merchant->db_host ?: $defaults['host'],
            'port' => $merchant->db_port ?: $defaults['port'],
            'database' => $merchant->db_database,
            'username' => $ownLogin ? $merchant->db_username : $defaults['username'],
            'password' => $ownLogin ? (string) $merchant->db_password : $defaults['password'],
        ])]);
        DB::purge($name);

        return $name;
    }
}
