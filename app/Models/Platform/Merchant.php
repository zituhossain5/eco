<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A store on the platform. Its data lives in its own database (db_*), never in
 * the platform database.
 */
class Merchant extends Model
{
    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'active',
        'expired_access' => 'closed',
    ];

    protected $hidden = ['db_password'];

    protected $casts = [
        'db_password' => 'encrypted',
        'suspended_at' => 'datetime',
    ];

    public function domains(): HasMany
    {
        return $this->hasMany(MerchantDomain::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function primaryHost(): ?string
    {
        return $this->domains()->orderByDesc('is_primary')->orderBy('id')->value('host');
    }

    /**
     * Where one-time links open: the store's subdomain of the platform, because a custom domain
     * is in somebody else's hands. A store without one uses its main domain.
     */
    public function linkHost(): ?string
    {
        return $this->domains()->where('type', 'subdomain')->orderBy('id')->value('host') ?? $this->primaryHost();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
