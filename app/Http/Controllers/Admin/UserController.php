<?php

namespace App\Http\Controllers\Admin;
use App\Access\AccessControl;
use App\Access\StaffRules;
use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Support\UserProfileImage;
use App\Models\User;
use Toastr;
use File;
use DB;
use Hash;
class UserController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly StaffRules $rules)
    {
    }

    public function index(Request $request)
    {
        // Old vendor/reseller accounts are not staff; owners are listed only for an owner.
        $actor = $request->user('admin');
        $data = User::with('roles.permissions', 'permissions')->orderBy('id', 'DESC')->get()
            ->reject(fn (User $user) => $this->access->isRemovedAccount($user))
            ->filter(fn (User $user) => $this->access->isOwner($actor) || ! $this->access->isOwner($user))
            ->values();
        $editable = $data->filter(fn (User $user) => $this->rules->canChangeUser($actor, $user))->modelKeys();

        return view('backEnd.users.index', compact('data', 'editable'));
    }

    public function create(Request $request)
    {
        $roles = $this->rules->assignableRoles($request->user('admin'));
        $offered = $this->access->grantableBy($request->user('admin'));

        return view('backEnd.users.create', compact('roles', 'offered'));
    }

    public function store(Request $request)
    {
        $actor = $request->user('admin');
        $input = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:72|same:confirm-password',
            'status' => 'nullable|boolean',
            'image' => ImageUpload::rules('profile', true),
            ...$this->accessRules($actor, 'required'),
        ], $this->accessMessages());

        $image = UserProfileImage::store($request->file('image'));

        try {
            DB::transaction(function () use ($actor, $input, $image, $request) {
                $user = User::create([
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'password' => Hash::make($input['password']),
                    'status' => $request->boolean('status') ? 1 : 0,
                    'image' => $image,
                ]);
                $user->syncRoles($input['roles']);
                $this->rules->savePermissions($actor, $user, $input['permissions'] ?? []);
            });
        } catch (\Throwable $exception) {
            UserProfileImage::discard($image);
            throw $exception;
        }

        Toastr::success('Success','Data insert successfully');
        return redirect()->route('users.index');
    }

    public function edit(Request $request, $id)
    {
        $actor = $request->user('admin');
        $edit_data = User::findOrFail($id);
        abort_unless($actor->is($edit_data) || $this->rules->canChangeUser($actor, $edit_data), 403);

        $roles = $actor->is($edit_data) ? $edit_data->roles : $this->rules->assignableRoles($actor);
        $offered = $this->access->grantableBy($actor);

        return view('backEnd.users.edit', compact('edit_data', 'roles', 'offered'));
    }

    public function update(Request $request)
    {
        $id = $request->validate(['hidden_id' => 'required|integer'])['hidden_id'];
        $user = User::findOrFail($id);
        $actor = $request->user('admin');
        $editingSelf = $actor->is($user);
        abort_unless($editingSelf || $this->rules->canChangeUser($actor, $user), 403);

        if ($request->exists('confirm-password')) {
            if (! $request->exists('password_confirmation')) {
                $request->merge(['password_confirmation' => $request->input('confirm-password')]);
            }
            $request->offsetUnset('confirm-password');
        }

        $rules = [
            'name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'password' => 'nullable|required_with:password_confirmation|string|min:8|max:72',
            'password_confirmation' => 'nullable|required_with:password|string|same:password',
            'image' => ImageUpload::rules('profile'),
        ];
        if (! $editingSelf) {
            if ($actor->can('staff.deactivate')) {
                $rules['status'] = 'sometimes|required|boolean';
            }
            $rules += $this->accessRules($actor, 'sometimes|required') + ['permissions_sent' => 'sometimes|boolean'];
        }

        $input = $request->validate($rules, [
            'password_confirmation.required_with' => 'Confirm the new password.',
            'password_confirmation.same' => 'The new passwords do not match.',
            ...$this->accessMessages(),
        ]);

        $attributes = collect($input)->only(['name', 'email', 'status'])->all();
        if (filled($input['password'] ?? null)) {
            $attributes['password'] = Hash::make($input['password']);
        }

        $image = $request->hasFile('image') ? UserProfileImage::store($request->file('image')) : null;

        try {
            DB::transaction(function () use ($actor, $user, $input, $attributes, $image) {
                $user = User::lockForUpdate()->findOrFail($user->id);
                $previousImage = $user->image;

                if (! $user->update($image === null ? $attributes : [...$attributes, 'image' => $image])) {
                    throw new \RuntimeException('User update was cancelled.');
                }

                if (isset($input['roles'])) {
                    $user->syncRoles($input['roles']);
                }
                if (! empty($input['permissions_sent'])) {
                    $this->rules->savePermissions($actor, $user, $input['permissions'] ?? []);
                }

                if ($image !== null && $previousImage !== null) {
                    DB::afterCommit(function () use ($previousImage) {
                        try {
                            UserProfileImage::removeUnused($previousImage);
                        } catch (\Throwable $exception) {
                            report($exception);
                        }
                    });
                }
            });
        } catch (\Throwable $exception) {
            if ($image !== null) {
                UserProfileImage::discard($image);
            }
            throw $exception;
        }

        Toastr::success('User updated successfully', 'Success');
        return redirect()->route('users.index');
    }

    public function inactive(Request $request)
    {
        $inactive = $this->changeableUser($request);
        $inactive->status = 0;
        $inactive->save();
        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }
    public function active(Request $request)
    {
        $active = $this->changeableUser($request);
        $active->status = 1;
        $active->save();
        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }
    public function destroy(Request $request)
    {
        $delete_data = $this->changeableUser($request);
        if($delete_data->id!=1){
           File::delete($delete_data->image);
            $delete_data->delete();
            Toastr::success('Success','Data delete successfully'); 
        }else{
            Toastr::success('error','Data delete unsuccessfully'); 
        }
        
        return redirect()->back();
    }

    /** The account a list button points at, if this person may change it. */
    private function changeableUser(Request $request): User
    {
        $user = User::findOrFail($request->hidden_id);
        abort_unless($this->rules->canChangeUser($request->user('admin'), $user), 403);

        return $user;
    }

    /** Roles and personal permissions: only what the person saving the form may give. */
    private function accessRules(User $actor, string $presence): array
    {
        return [
            'roles' => $presence.'|array',
            'roles.*' => ['required', 'string', 'distinct', Rule::in($this->rules->assignableRoles($actor)->pluck('name')->all())],
            'permissions' => 'sometimes|array',
            'permissions.*' => ['string', Rule::in($this->access->grantableBy($actor))],
        ];
    }

    private function accessMessages(): array
    {
        return [
            'roles.*.in' => 'You cannot give this role.',
            'permissions.*.in' => 'You cannot give a permission you do not have yourself.',
        ];
    }
}
