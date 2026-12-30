<?php

namespace App\Access;

use App\Models\User;
use App\Platform\Activity;
use Closure;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Writes changes to the staff and roles of the current store to the activity log: only what is
 * different, before and after. Without the platform there is no log and nothing is written.
 */
class StaffLog
{
    public function __construct(private readonly Activity $activity)
    {
    }

    public function created(User|Role $holder): void
    {
        $this->activity->inStore($this->kind($holder).'.created', $this->subject($holder), new: array_filter($this->describe($holder), fn ($value) => $value !== []));
    }

    /** Runs $change and logs what it did to the account or role. */
    public function change(User|Role $holder, Closure $change): mixed
    {
        $before = $this->describe($holder);
        $result = $change();
        $after = $this->describe($holder);

        [$had, $has] = [$before['permissions'], $after['permissions']];
        unset($before['permissions'], $after['permissions']);
        $new = array_filter($after, fn ($value, string $key) => $value !== $before[$key], ARRAY_FILTER_USE_BOTH);
        $old = array_intersect_key($before, $new);
        $new += array_filter(['added' => array_values(array_diff($has, $had)), 'removed' => array_values(array_diff($had, $has))]);
        if ($new) {
            $this->activity->inStore($this->kind($holder).'.updated', $after['email'] ?? $after['name'], $old, $new);
        }

        return $result;
    }

    /**
     * Read again from the database, so it is what was really saved. A person's permissions are the
     * extra ones, besides the role; "not_allowed" is what the role has but this person may not do.
     */
    private function describe(User|Role $holder): array
    {
        $holder = $holder->fresh('permissions');
        $off = $holder->permissions->pluck('name')->filter(fn (string $name) => str_starts_with($name, AccessControl::OFF))
            ->map(fn (string $name) => Str::after($name, AccessControl::OFF))->sort()->values()->all();
        $permissions = ['permissions' => $holder->permissions->pluck('name')->filter(fn (string $name) => PermissionCatalog::has($name))->sort()->values()->all()];

        return $holder instanceof Role
            ? ['name' => $holder->name] + $permissions
            : ['name' => $holder->name, 'email' => $holder->email, 'role' => $holder->roles->pluck('name')->sort()->implode(', '), 'active' => (int) $holder->status === 1, 'not_allowed' => $off] + $permissions;
    }

    private function kind(User|Role $holder): string
    {
        return $holder instanceof Role ? 'role' : 'staff';
    }

    private function subject(User|Role $holder): string
    {
        return $holder instanceof Role ? $holder->name : $holder->email;
    }
}
