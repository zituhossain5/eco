<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One permission the system admin added to (allowed = true) or removed from
 * (allowed = false) a single store. See App\Access\AccessControl.
 */
class MerchantPermissionOverride extends Model
{
    protected $connection = 'platform';

    protected $fillable = ['merchant_id', 'permission', 'allowed'];

    protected $casts = ['allowed' => 'boolean'];

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
