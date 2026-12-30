@extends('platform.layouts.app')
@section('title', $user->exists ? $user->name : 'New system account')

@php $checked = (array) old('permissions', $user->permissions ?? []); @endphp

@section('content')
<form method="POST" action="{{ $user->exists ? route('platform.staff.update', $user) : route('platform.staff.store') }}">
    @csrf
    @if($user->exists) @method('PUT') @endif
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-body">
                    <x-panel.field name="name" label="Name" :value="$user->name" required maxlength="255" />
                    <x-panel.field name="email" label="Email" type="email" :value="$user->email" required maxlength="191" />
                    <x-panel.field name="role" label="Role" :value="$user->role ?? 'staff'" :options="['staff' => 'System staff: only what is ticked', 'admin' => 'System admin: everything']" />
                    @if($user->exists)
                    <x-panel.field name="is_active" label="Status" :value="(int) $user->is_active" :options="[1 => 'Active', 0 => 'Off, cannot log in']" />
                    @else
                    <p class="form-text">The person gets a link to choose a password, and sets up a code on the phone at the first login.</p>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-6" id="staff-permissions">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">May do</h2>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @foreach($presets as $name => $permissions)
                        <button type="button" class="btn btn-sm btn-light" data-preset='@json($permissions)'>Tick for {{ $name }}</button>
                        @endforeach
                    </div>
                    @foreach($labels as $permission => $label)
                    <div class="form-check mb-1">
                        <input type="checkbox" class="form-check-input" name="permissions[]" value="{{ $permission }}" id="p-{{ str_replace('.', '-', $permission) }}" @checked(in_array($permission, $checked, true))>
                        <label class="form-check-label" for="p-{{ str_replace('.', '-', $permission) }}">{{ $label }}</label>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    <button type="submit" class="btn btn-primary mb-4">{{ $user->exists ? 'Save' : 'Make account' }}</button>
</form>

@if($user->exists)
<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">Cannot log in?</h2>
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('platform.staff.link', $user) }}" data-confirm="Send {{ $user->email }} a link to choose a new password?">@csrf<button type="submit" class="btn btn-light">Password link</button></form>
            @unless($user->is(auth('platform')->user()))
            <form method="POST" action="{{ route('platform.staff.reset-two-factor', $user) }}" data-confirm="Reset the second login step of {{ $user->name }}? Only do this when you are sure who is asking.">@csrf<button type="submit" class="btn btn-outline-danger">Lost phone: reset the second step</button></form>
            @endunless
        </div>
    </div>
</div>
@endif
@endsection

@section('script')
<script>
    (() => {
        const role = document.getElementById('role');
        const box = document.getElementById('staff-permissions');
        const show = () => { box.hidden = role.value === 'admin'; };
        role.addEventListener('change', show);
        show();
        box.querySelectorAll('[data-preset]').forEach(button => button.addEventListener('click', () => {
            const names = JSON.parse(button.dataset.preset);
            box.querySelectorAll('input[type="checkbox"]').forEach(input => { input.checked = names.includes(input.value); });
        }));
    })();
</script>
@endsection
