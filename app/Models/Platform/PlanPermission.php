<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;

/** One dashboard permission (App\Access\PermissionCatalog) included in a plan. */
class PlanPermission extends Model
{
    public $timestamps = false;

    protected $connection = 'platform';

    protected $fillable = ['plan_id', 'permission'];
}
