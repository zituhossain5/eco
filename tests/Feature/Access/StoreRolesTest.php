<?php

namespace Tests\Feature\Access;

use App\Access\PermissionCatalog;
use App\Access\StoreRoles;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStaff;
use Tests\TestCase;

/** The data step: old permission names become new ones, and the ready-made roles are added. */
class StoreRolesTest extends TestCase
{
    use DatabaseTransactions, MakesStaff;

    protected function setUp(): void
    {
        parent::setUp();
        // The same start whether or not the migration has run on this test database.
        StoreRoles::uninstall(DB::connection());
    }

    public function test_old_names_are_converted_and_the_old_rows_stay_for_a_rollback(): void
    {
        $role = $this->roleWith('order-list', 'expense-list', 'expense-edit', 'permission-edit', 'database-backup-download', 'error-log-view');
        $person = $this->account();
        $person->givePermissionTo(Permission::findOrCreate('blog-create', 'admin'));

        StoreRoles::install(DB::connection());

        $names = $role->fresh()->permissions->pluck('name');
        $this->assertEqualsCanonicalizing(
            ['order-list', 'expense-list', 'expense-edit', 'permission-edit', 'database-backup-download', 'error-log-view',
                'orders.view', 'orders.print_invoice', 'orders.duplicate_check', 'customers.view_phone', 'refunds.view',
                'expenses.view', 'expenses.export'],
            $names->all());
        $this->assertTrue($person->fresh()->can('blog.create'));

        StoreRoles::uninstall(DB::connection());

        $this->assertEqualsCanonicalizing(['order-list', 'expense-list', 'expense-edit', 'permission-edit', 'database-backup-download', 'error-log-view'],
            Role::findById($role->id, 'admin')->permissions()->pluck('name')->all());
        $this->assertSame(0, Permission::whereIn('name', PermissionCatalog::names())->count());
    }

    public function test_ready_made_roles_are_added_once_and_later_edits_are_kept(): void
    {
        StoreRoles::install(DB::connection());

        foreach (['Manager', 'Order Processor', 'Inventory Staff', 'Marketing', 'Accountant'] as $name) {
            $this->assertGreaterThan(3, Role::findByName($name, 'admin')->permissions()->count(), $name);
        }
        $this->assertFalse(Role::findByName('Order Processor', 'admin')->permissions()->where('name', 'reports.view_revenue')->exists());

        $marketing = Role::findByName('Marketing', 'admin');
        $marketing->permissions()->detach();
        StoreRoles::install(DB::connection());
        $this->assertSame(0, $marketing->permissions()->count());
        $this->assertSame(1, Role::where('name', 'Marketing')->count());
    }

    public function test_every_new_name_used_by_the_data_step_is_in_the_catalog_and_no_server_tool_is(): void
    {
        $used = collect(StoreRoles::OLD_NAMES)->flatten();
        foreach (array_keys(StoreRoles::READY_MADE) as $role) {
            $used = $used->merge(StoreRoles::readyMade($role));
        }

        $this->assertSame([], $used->unique()->reject(fn ($name) => in_array($name, PermissionCatalog::storeNames(), true))->values()->all());
    }

    public function test_rollback_keeps_a_ready_made_role_that_somebody_uses(): void
    {
        StoreRoles::install(DB::connection());
        $this->account()->assignRole('Manager');

        StoreRoles::uninstall(DB::connection());

        $this->assertSame(['Manager'], Role::whereIn('name', array_keys(StoreRoles::READY_MADE))->pluck('name')->all());
    }
}
