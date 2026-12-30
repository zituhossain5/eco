<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One visit of a system account to a store's dashboard. Written only by App\Platform\SupportSession. */
class SupportLogin extends Model
{
    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected $casts = ['token_expires_at' => 'datetime', 'started_at' => 'datetime', 'ends_at' => 'datetime', 'ended_at' => 'datetime'];

    public function platformUser(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class);
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
