<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccessControl;
use App\Access\StaffLog;
use App\Access\StaffRules;
use App\Http\Controllers\Controller;
use App\Platform\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Toastr;

class RoleController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly StaffRules $rules, private readonly StaffLog $log)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user('admin');
        $show_data = $this->rules->visibleRoles($user);

        return view('backEnd.roles.index', [
            'show_data' => $show_data,
            'editable' => $show_data->filter(fn (Role $role) => $this->rules->canChangeRole($user, $role))->pluck('id')->all(),
        ]);
    }

    public function create(Request $request)
    {
        return view('backEnd.roles.create', ['offered' => $this->access->grantableBy($request->user('admin'))]);
    }

    public function store(Request $request)
    {
        $input = $this->validated($request);
        DB::transaction(function () use ($request, $input) {
            $role = Role::create(['name' => $input['name'], 'guard_name' => 'admin']);
            $this->rules->savePermissions($request->user('admin'), $role, $input['permission']);
            $this->log->created($role);
        });

        Toastr::success('Role saved', 'Success');

        return redirect()->route('roles.index');
    }

    public function show(Request $request, $id)
    {
        $role = $this->rules->visibleRoles($request->user('admin'))->firstWhere('id', (int) $id);
        abort_if($role === null, 404);

        return view('backEnd.roles.show', [
            'role' => $role,
            'rolePermissions' => $role->permissions->pluck('name')->filter(fn (string $name) => $this->access->storeAllows($name))->values(),
        ]);
    }

    public function edit(Request $request, $id)
    {
        return view('backEnd.roles.edit', [
            'edit_data' => $this->changeable($request, $id),
            'offered' => $this->access->grantableBy($request->user('admin')),
        ]);
    }

    public function update(Request $request)
    {
        $role = $this->changeable($request, $request->input('hidden_id'));
        $input = $this->validated($request, $role);
        DB::transaction(fn () => $this->log->change($role, function () use ($request, $role, $input) {
            $role->update(['name' => $input['name']]);
            $this->rules->savePermissions($request->user('admin'), $role, $input['permission']);
        }));

        Toastr::success('Role updated', 'Success');

        return redirect()->route('roles.index');
    }

    public function destroy(Request $request, Activity $activity)
    {
        $role = $this->changeable($request, $request->input('hidden_id'));
        if (DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $role->id)->exists()) {
            Toastr::error('Give the staff with this role another role first.', 'Role is in use');

            return redirect()->back();
        }
        $role->delete();
        $activity->inStore('role.deleted', $role->name);
        Toastr::success('Role deleted', 'Success');

        return redirect()->back();
    }

    private function changeable(Request $request, $id): Role
    {
        $role = Role::with('permissions')->where('guard_name', 'admin')->findOrFail((int) $id);
        abort_unless($this->rules->canChangeRole($request->user('admin'), $role), 403, 'You cannot change this role.');

        return $role;
    }

    /** @return array{name: string, permission: list<string>} */
    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->where('guard_name', 'admin')->ignore($role?->id),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (StaffRules::isReservedName((string) $value)) {
                        $fail('This role name is reserved. Choose another name.');
                    }
                }],
            'permission' => ['required', 'array'],
            'permission.*' => ['string', Rule::in($this->access->grantableBy($request->user('admin')))],
        ], [
            'permission.required' => 'Choose at least one permission.',
            'permission.*.in' => 'You can only give permissions that you have yourself.',
        ]);
    }
}
