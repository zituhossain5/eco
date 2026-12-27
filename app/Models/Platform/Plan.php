<?php

namespace App\Models\Platform;

use App\Subscriptions\Length;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a store pays for: price, length, menu access and limits (null = no limit). */
class Plan extends Model
{
    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $attributes = ['length_count' => 1, 'length_unit' => 'year', 'is_active' => true];

    protected $casts = [
        'price' => 'decimal:2', 'length_count' => 'integer', 'max_staff' => 'integer', 'max_products' => 'integer', 'is_active' => 'boolean',
    ];

    public function permissions(): HasMany
    {
        return $this->hasMany(PlanPermission::class);
    }

    public function includes(string $permission): bool
    {
        return $this->permissions->contains('permission', $permission);
    }

    public function length(): Length
    {
        return new Length($this->length_count, $this->length_unit);
    }
}
