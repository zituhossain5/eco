<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One change on the platform. Written only by App\Platform\Activity; never changed or deleted. */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array', 'via_support' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A line of the activity log is never changed.'));
        static::deleting(fn () => throw new LogicException('A line of the activity log is never deleted.'));
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }
}
