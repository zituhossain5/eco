@extends('platform.layouts.app')
@section('title', 'System accounts')

@section('actions')<a href="{{ route('platform.staff.create') }}" class="btn btn-primary">New account</a>@endsection

@section('content')
<div class="card">
    <div class="card-body">
        <p>People of your own company. Store owners and their staff are on each store's page.</p>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Name</th><th>May do</th><th>Status</th><th>Last login</th></tr></thead>
                <tbody>
                    @foreach($users as $user)
                    <tr>
                        <td><a href="{{ route('platform.staff.edit', $user) }}" class="fw-bold">{{ $user->name }}</a><br><small class="text-muted text-break">{{ $user->email }}</small></td>
                        <td>{{ $user->isAdmin() ? 'Everything (system admin)' : (implode(', ', array_intersect_key($labels, array_flip($user->permissions ?? []))) ?: 'Nothing yet') }}</td>
                        <td><span class="badge bg-{{ $user->is_active ? 'success' : 'secondary' }}">{{ $user->is_active ? 'Active' : 'Off' }}</span>@if($user->is_active && ! $user->password)<br><small class="text-muted">no password yet</small>@endif</td>
                        <td class="text-nowrap">{{ \App\Support\PanelFormat::time($user->last_login_at) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
