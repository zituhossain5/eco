<?php

namespace App\Http\Controllers\Platform;

use App\Access\SystemPermissions;
use App\Models\Platform\PlatformUser;
use App\Platform\Activity;
use App\Platform\Invitations;
use App\Platform\SystemAccounts;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** System admins and system staff. Only for system admins. */
class SystemStaffController extends PanelController
{
    /** Ready-made tick lists to start from. */
    public const PRESETS = [
        'Support' => ['platform.merchants.view', 'platform.support.login', 'platform.logs.view'],
        'Billing' => ['platform.merchants.view', 'platform.subscriptions.manage', 'platform.payments.view', 'platform.payments.approve'],
    ];

    public function __construct(private readonly SystemAccounts $accounts, private readonly Invitations $invitations, private readonly Activity $activity)
    {
    }

    public function index()
    {
        return view('platform.staff.index', ['users' => PlatformUser::orderByDesc('is_active')->orderBy('name')->get(), 'labels' => SystemPermissions::staffLabels()]);
    }

    public function create()
    {
        return $this->form(new PlatformUser(['name' => '']));
    }

    public function store(Request $request)
    {
        $input = $this->input($request);
        $user = $this->accounts->create($input['name'], $input['email'], $input['role'], $input['permissions'] ?? []);

        return $this->sendLink($user, 'The account is made.');
    }

    public function edit(PlatformUser $platformUser)
    {
        return $this->form($platformUser);
    }

    public function update(Request $request, PlatformUser $platformUser)
    {
        $input = $this->input($request, $platformUser);
        $this->guarded(fn () => $this->accounts->update($platformUser, [
            'name' => $input['name'], 'email' => $input['email'], 'role' => $input['role'],
            'permissions' => $input['permissions'] ?? [], 'is_active' => (bool) $input['is_active'],
        ], $this->me()));

        return redirect()->route('platform.staff.index')->with('success', 'Saved. It counts from the next click.');
    }

    public function link(PlatformUser $platformUser)
    {
        $this->activity->record('system.link_sent', null, $platformUser->email);

        return $this->sendLink($platformUser, 'A new password link is made; older links no longer work.');
    }

    public function resetTwoFactor(PlatformUser $platformUser)
    {
        $this->guarded(fn () => $this->accounts->resetTwoFactor($platformUser, $this->me()));

        return redirect()->route('platform.staff.edit', $platformUser)->with('success', 'At the next login this person sets up the second step again.');
    }

    private function sendLink(PlatformUser $user, string $done)
    {
        return $this->withLink(redirect()->route('platform.staff.index'), $done, $this->invitations->forSystemUser($user, $this->me()), $user->email, 'the system admin panel');
    }

    private function form(PlatformUser $user)
    {
        return view('platform.staff.form', ['user' => $user, 'labels' => SystemPermissions::staffLabels(), 'presets' => self::PRESETS]);
    }

    private function input(Request $request, ?PlatformUser $user = null): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->string('email')))]);

        return $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:191', Rule::unique(PlatformUser::class, 'email')->ignore($user)],
            'role' => 'required|in:admin,staff',
            'permissions' => 'array', 'permissions.*' => Rule::in(SystemPermissions::staffNames()),
        ] + ($user ? ['is_active' => 'required|boolean'] : []));
    }
}
