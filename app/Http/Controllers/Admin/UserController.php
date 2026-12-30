<?php

namespace App\Http\Controllers\Admin;
use App\Access\AccessControl;
use App\Access\StaffLog;
use App\Access\StaffRules;
use App\Http\Controllers\Controller;
use App\Platform\Activity;
use App\Platform\StaffInvites;
use App\Platform\SupportSession;
use App\Subscriptions\PlanLimits;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Support\UserProfileImage;
use App\Models\User;
use Toastr;
use DB;
use Hash;
class UserController extends Controller
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly StaffRules $rules,
        private readonly StaffLog $log,
        private readonly Activity $activity,
        private readonly StaffInvites $invites,
        private readonly SupportSession $support,
    ) {
    }

    public function index(Request $request, PlanLimits $limits)
    {
        // Old vendor/reseller accounts are not staff; owners are listed only for an owner.
        $actor = $request->user('admin');
        $data = User::with('roles.permissions', 'permissions')->orderBy('id', 'DESC')->get()
            ->reject(fn (User $user) => $this->access->isRemovedAccount($user))
            ->filter(fn (User $user) => $this->access->isOwner($actor) || ! $this->access->isOwner($user))
            ->values();
        $editable = $data->filter(fn (User $user) => $this->rules->canChangeUser($actor, $user))->modelKeys();

        return view('backEnd.users.index', compact('data', 'editable') + [
            'invites' => $this->invites->enabled(), 'waiting' => $this->invites->waiting($data), 'usage' => $limits->usage()['staff'] ?? null,
            'visiting' => $this->support->current() !== null,
        ]);
    }

    public function create(Request $request)
    {
        $roles = $this->rules->assignableRoles($request->user('admin'));
        $offered = $this->access->grantableBy($request->user('admin'));

        return view('backEnd.users.create', compact('roles', 'offered') + ['invites' => $this->invites->enabled()]);
    }

    public function store(Request $request)
    {
        $actor = $request->user('admin');
        $input = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            // With a one-time link the person chooses it; a password sent anyway is not used.
            ...($this->invites->enabled() ? [] : ['password' => 'required|string|min:8|max:72|same:confirm-password']),
            'status' => 'nullable|boolean',
            'image' => ImageUpload::rules('profile'),
            ...$this->accessRules($actor, 'required'),
        ], $this->accessMessages());

        $image = $request->hasFile('image') ? UserProfileImage::store($request->file('image')) : null;

        try {
            $user = DB::transaction(function () use ($actor, $input, $image, $request) {
                $user = User::create([
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'password' => Hash::make($input['password'] ?? Str::random(40)),
                    'status' => $request->boolean('status') ? 1 : 0,
                ] + ($image === null ? [] : ['image' => $image]));
                $user->syncRoles($input['roles']);
                if (! empty($input['permissions_sent'])) {
                    $this->rules->savePersonalAccess($actor, $user, $input['permissions'] ?? []);
                }
                $this->log->created($user);

                return $user;
            });
        } catch (\Throwable $exception) {
            if ($image !== null) {
                UserProfileImage::discard($image);
            }
            throw $exception;
        }

        if ($this->invites->enabled() && $this->access->isActive($user)) {
            return $this->invites->send(redirect()->route('users.index'), "{$user->name} is added.", $user, $actor);
        }

        Toastr::success('Success','Data insert successfully');
        return redirect()->route('users.index');
    }

    public function edit(Request $request, $id)
    {
        $actor = $request->user('admin');
        $edit_data = User::findOrFail($id);
        $visiting = $this->support->current() !== null;
        abort_unless($actor->is($edit_data) ? ! $visiting : $this->rules->canChangeUser($actor, $edit_data), 403);

        $roles = $actor->is($edit_data) ? $edit_data->roles : $this->rules->assignableRoles($actor);
        $offered = $this->access->grantableBy($actor);

        return view('backEnd.users.edit', compact('edit_data', 'roles', 'offered', 'visiting') + [
            'invites' => $this->invites->enabled(), 'held' => $this->access->held($edit_data)->all(),
        ]);
    }

    public function update(Request $request)
    {
        $id = $request->validate(['hidden_id' => 'required|integer'])['hidden_id'];
        $user = User::findOrFail($id);
        $actor = $request->user('admin');
        $editingSelf = $actor->is($user);
        // "Log in as merchant": roles and permissions of others only, never who somebody is or how they log in.
        $visiting = $this->support->current() !== null;
        abort_unless($editingSelf ? ! $visiting : $this->rules->canChangeUser($actor, $user), 403);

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
        if ($visiting) {
            $rules = [];
        } elseif (! $editingSelf && $this->invites->enabled()) {
            $rules['password'] = 'prohibited';
        }
        if (! $editingSelf) {
            if ($actor->can('staff.deactivate')) {
                $rules['status'] = 'sometimes|required|boolean';
            }
            $rules += $this->accessRules($actor, 'sometimes|required');
        }

        $input = $request->validate($rules, [
            'password_confirmation.required_with' => 'Confirm the new password.',
            'password_confirmation.same' => 'The new passwords do not match.',
            'password.prohibited' => 'Send a password link instead; everybody chooses their own password.',
            ...$this->accessMessages(),
        ]);

        $attributes = collect($input)->only(['name', 'email', 'status'])->all();
        if (filled($input['password'] ?? null)) {
            $attributes['password'] = Hash::make($input['password']);
        }

        $image = isset($input['image']) ? UserProfileImage::store($request->file('image')) : null;

        try {
            DB::transaction(function () use ($actor, $user, $input, $attributes, $image) {
                $user = User::lockForUpdate()->findOrFail($user->id);
                $previousImage = $user->image;

                $this->log->change($user, function () use ($actor, $user, $input, $attributes, $image) {
                    if (! $user->update($image === null ? $attributes : [...$attributes, 'image' => $image])) {
                        throw new \RuntimeException('User update was cancelled.');
                    }

                    if (isset($input['roles'])) {
                        $user->syncRoles($input['roles']);
                    }
                    if (! empty($input['permissions_sent'])) {
                        $this->rules->savePersonalAccess($actor, $user, $input['permissions'] ?? []);
                    }
                });
                if (isset($attributes['password'])) {
                    $this->activity->inStore('staff.password_changed', $user->email);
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
        $this->log->change($inactive, fn () => $inactive->update(['status' => 0]));
        Toastr::success('Success','Data inactive successfully');
        return redirect()->back();
    }
    public function active(Request $request)
    {
        $active = $this->changeableUser($request);
        $this->log->change($active, fn () => $active->update(['status' => 1]));
        Toastr::success('Success','Data active successfully');
        return redirect()->back();
    }

    /** Reset access: a new one-time link to choose a password. The old password works until then. */
    public function link(Request $request)
    {
        abort_unless($this->invites->enabled(), 404);
        $user = $this->changeableUser($request);
        if (! $this->access->isActive($user)) {
            return redirect()->route('users.index')->with('warning', "{$user->name} is switched off. Activate the account first.");
        }
        $this->activity->inStore('staff.link_sent', $user->email);

        return $this->invites->send(redirect()->route('users.index'), 'A new password link is made; older links no longer work.', $user, $request->user('admin'));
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
            // The list was on the form: what is not ticked is switched off for this person.
            'permissions_sent' => 'sometimes|boolean',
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
