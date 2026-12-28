@extends('platform.layouts.app')
@php
    $store = $status->merchant;
    $access = app(\App\Access\AccessControl::class);
    $mayLink = auth('platform')->user()->allows('platform.merchants.manage');
    $manage = auth('platform')->user()->isAdmin();
    $roleOptions = $roles->mapWithKeys(fn ($role) => [$role->id => $role->name === 'Admin' ? 'Admin (store owner)' : $role->name])->all();
@endphp

@section('content')
@include('platform.stores.tabs')

<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">Accounts</h2>
        @if($users === null)
        <p class="mb-0 text-danger">The store's database cannot be opened, so its accounts cannot be shown.</p>
        @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Name</th><th>Role</th><th>Status</th>@if($mayLink)<th><span class="visually-hidden">Change</span></th>@endif</tr></thead>
                <tbody>
                    @foreach($users as $user)
                    @php $isOwner = $access->isOwner($user); $active = $access->isActive($user); $roleId = $user->roles->first()?->id; @endphp
                    <tr>
                        <td>{{ $user->name }}<br><small class="text-muted text-break">{{ $user->email }}</small></td>
                        <td>{{ $isOwner ? 'Store owner' : ($user->roles->pluck('name')->implode(', ') ?: 'No role') }}</td>
                        <td><span class="badge bg-{{ $active ? 'success' : 'secondary' }}">{{ $active ? 'Active' : 'Off' }}</span></td>
                        @if($mayLink)
                        <td>
                            <div class="d-flex flex-wrap gap-2 justify-content-end">
                                @if($manage)
                                <form method="POST" action="{{ route('platform.stores.staff.update', [$store, $user->id]) }}" class="d-flex gap-2">
                                    @csrf @method('PUT')
                                    <select name="role_id" class="form-select form-select-sm w-auto" aria-label="Role of {{ $user->name }}">
                                        @unless($roleId)<option value="">Choose a role</option>@endunless
                                        @foreach($roleOptions as $id => $label)<option value="{{ $id }}" @selected($id === $roleId)>{{ $label }}</option>@endforeach
                                    </select>
                                    <select name="active" class="form-select form-select-sm w-auto" aria-label="Status of {{ $user->name }}">
                                        <option value="1" @selected($active)>Active</option>
                                        <option value="0" @selected(! $active)>Off</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-light">Save<span class="visually-hidden"> {{ $user->name }}</span></button>
                                </form>
                                @endif
                                <form method="POST" action="{{ route('platform.stores.staff.link', [$store, $user->id]) }}" data-confirm="Send {{ $user->email }} a link to choose a new password?">@csrf<button type="submit" class="btn btn-sm btn-light">Password link<span class="visually-hidden"> for {{ $user->name }}</span></button></form>
                            </div>
                        </td>
                        @endif
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($manage)<p class="form-text mb-0">To give the store to somebody else: give the new person the Admin role first, then switch the old owner off.</p>@endif
        @endif
    </div>
</div>

@if($manage && $users !== null)
<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">New account</h2>
        <form method="POST" action="{{ route('platform.stores.staff.store', $store) }}" class="row g-2">
            @csrf
            <x-panel.field group="col-md-4" name="name" label="Name" required maxlength="255" />
            <x-panel.field group="col-md-4" name="email" label="Email" type="email" required maxlength="191" />
            <x-panel.field group="col-md-2" name="role_id" label="Role" :options="$roleOptions" />
            <div class="col-md-2"><label class="form-label d-none d-md-block" aria-hidden="true">&nbsp;</label><button type="submit" class="btn btn-primary w-100">Add account</button></div>
        </form>
        <p class="form-text mb-0">The person gets a link to choose a password.</p>
    </div>
</div>
@endif
@endsection
