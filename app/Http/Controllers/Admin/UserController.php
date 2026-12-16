<?php

namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Illuminate\Validation\Rule;
use App\Support\UserProfileImage;
use App\Models\User;
use Toastr;
use File;
use DB;
use Hash;
class UserController extends Controller
{
    public function index(Request $request)
    {
        // ✅ Filter out Vendor and Reseller users - only show Admin/Staff users
        $data = User::whereNull('vendor_id') // Exclude vendor users
            ->where(function($query) {
                $query->where('role', '!=', 'reseller')
                      ->orWhereNull('role');
            })
            ->whereDoesntHave('roles', function($q) {
                $q->whereIn('name', ['vendor', 'reseller']);
            })
            ->orderBy('id','DESC')
            ->get();
        
        return view('backEnd.users.index',compact('data'));
    }
    
    public function create()
    {
        $roles = Role::select('name')->get();
        return view('backEnd.users.create',compact('roles'));
    }
    
    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|same:confirm-password',
            'roles' => 'required',
            'image' => ImageUpload::rules('profile', true)
        ]);
        $imageUrl = UserProfileImage::store($request->file('image'));

        $input = $request->all();
        $input['password'] = Hash::make($input['password']);
        $input['image'] = $imageUrl;
        
        $user = User::create($input);
        $user->assignRole($request->input('roles'));
        Toastr::success('Success','Data insert successfully');
        return redirect()->route('users.index');
    }
    
    public function edit($id)
    {
        $edit_data = User::findOrFail($id);
        $roles = Role::where('guard_name', 'admin')->get();
        return view('backEnd.users.edit',compact('edit_data','roles'));
    }
    
    public function update(Request $request)
    {
        $id = $request->validate(['hidden_id' => 'required|integer'])['hidden_id'];
        $user = User::findOrFail($id);
        $editingSelf = (int) $request->user('admin')?->id === (int) $user->id;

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
            $rules['status'] = 'sometimes|required|boolean';
            $rules['roles'] = 'sometimes|required|array';
            $rules['roles.*'] = ['required', 'string', 'distinct', Rule::exists('roles', 'name')->where('guard_name', 'admin')];
        }

        $input = $request->validate($rules, [
            'password_confirmation.required_with' => 'Confirm the new password.',
            'password_confirmation.same' => 'The new passwords do not match.',
        ]);

        $attributes = collect($input)->only(['name', 'email', 'status'])->all();
        if (filled($input['password'] ?? null)) {
            $attributes['password'] = Hash::make($input['password']);
        }

        $image = $request->hasFile('image') ? UserProfileImage::store($request->file('image')) : null;

        try {
            DB::transaction(function () use ($user, $input, $attributes, $image) {
                $user = User::lockForUpdate()->findOrFail($user->id);
                $previousImage = $user->image;

                if (! $user->update($image === null ? $attributes : [...$attributes, 'image' => $image])) {
                    throw new \RuntimeException('User update was cancelled.');
                }

                if (isset($input['roles'])) {
                    $user->syncRoles($input['roles']);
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
        $inactive = User::find($request->hidden_id);
        $inactive->status = 0;
        $inactive->save();
        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }
    public function active(Request $request)
    {
        $active = User::find($request->hidden_id);
        $active->status = 1;
        $active->save();
        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }
    public function destroy(Request $request)
    {

        $delete_data = User::find($request->hidden_id);
        if($delete_data->id!=1){
           File::delete($delete_data->image);
            $delete_data->delete();
            Toastr::success('Success','Data delete successfully'); 
        }else{
            Toastr::success('error','Data delete unsuccessfully'); 
        }
        
        return redirect()->back();
    }
}
