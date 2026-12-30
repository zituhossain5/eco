<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;

/** Read and written through App\Platform\PlatformSettings. */
class PlatformSetting extends Model
{
    protected $connection = 'platform';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];
}
