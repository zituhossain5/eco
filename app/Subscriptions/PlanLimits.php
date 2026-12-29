<?php

namespace App\Subscriptions;

use App\Access\AccessControl;
use App\Models\Platform\Plan;
use App\Models\Product;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * How many staff accounts and products a store's plan allows. Checked when the models save
 * (AppServiceProvider), so every form, import and HR page is covered. Only adding is blocked:
 * a store that moves to a smaller plan keeps everything it has.
 */
class PlanLimits
{
    public function __construct(private readonly CurrentStore $store)
    {
    }

    /** Active accounts count; store owners and the old vendor/reseller accounts do not. */
    public function checkStaff(User $user): void
    {
        $limit = $this->plan()?->max_staff;
        $turnsOn = (int) ($user->status ?? 1) === 1 && (! $user->exists || $user->isDirty('status'));
        if ($limit === null || ! $turnsOn || ($user->exists && app(AccessControl::class)->isOwner($user))) {
            return;
        }

        if ($this->activeStaff() >= $limit) {
            $this->refuse("Your plan allows {$limit} staff accounts. Turn one off first, or ask for a bigger plan.");
        }
    }

    public function checkProducts(): void
    {
        $limit = $this->plan()?->max_products;
        if ($limit !== null && Product::count() >= $limit) {
            $this->refuse("Your plan allows {$limit} products. Delete one first, or ask for a bigger plan.");
        }
    }

    /** @return array<string, array{used: int, limit: int}> "staff" and "products", only where the plan has a limit */
    public function usage(): array
    {
        $plan = $this->plan();

        return array_filter([
            'staff' => $plan?->max_staff === null ? null : ['used' => $this->activeStaff(), 'limit' => (int) $plan->max_staff],
            'products' => $plan?->max_products === null ? null : ['used' => Product::count(), 'limit' => (int) $plan->max_products],
        ]);
    }

    private function activeStaff(): int
    {
        return User::where('status', 1)->where('id', '!=', 1)
            ->whereDoesntHave('roles', fn ($role) => $role->whereIn('name', ['Admin', ...AccessControl::REMOVED_ROLES]))->count();
    }

    private function plan(): ?Plan
    {
        return $this->store->status()?->period?->plan;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['limit' => $message]);
    }
}
