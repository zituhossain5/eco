<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeUpdateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_employee_edit_form_can_save_with_its_put_override(): void
    {
        $admin = User::create([
            'name' => 'Employee Test Admin',
            'email' => 'admin-' . Str::uuid() . '@example.test',
            'password' => bcrypt('secret'),
            'status' => 1,
        ]);
        $admin->assignRole(Role::findOrCreate('Admin', 'admin'));
        $employee = Employee::create([
            'name' => 'Original Name',
            'email' => 'employee-' . Str::uuid() . '@example.test',
            'joining_date' => '2026-01-01',
            'basic_salary' => 20000,
            'status' => 'active',
        ]);
        $updateUrl = route('admin.employees.update', $employee->id);

        $this->actingAs($admin, 'admin')->get(route('admin.employees.edit', $employee->id))
            ->assertOk()
            ->assertSee('action="' . $updateUrl . '" method="POST"', false)
            ->assertSee('name="_method" value="PUT"', false);

        $this->post($updateUrl, [
            '_method' => 'PUT',
            'name' => 'Updated Name',
            'email' => $employee->email,
            'joining_date' => $employee->joining_date->toDateString(),
            'basic_salary' => $employee->basic_salary,
            'status' => $employee->status,
        ])
            ->assertRedirect(route('admin.employees.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Updated Name', $employee->fresh()->name);
    }
}
