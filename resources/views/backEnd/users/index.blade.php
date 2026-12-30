@extends('backEnd.layouts.master')
@section('title', 'Manage Users')

@section('css')
<link href="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-bs5/css/dataTables.bootstrap5.min.css" rel="stylesheet" type="text/css" />
<link href="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-responsive-bs5/css/responsive.bootstrap5.min.css" rel="stylesheet" type="text/css" />
<link href="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-buttons-bs5/css/buttons.bootstrap5.min.css" rel="stylesheet" type="text/css" />

<style>
    /* --- Modern Card --- */
    .card-modern {
        border: none;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        background: var(--spice-surface);
    }

    /* --- Table Styling --- */
    .table-modern th {
        background-color: var(--spice-surface);
        color: var(--spice-muted);
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        padding: 1rem;
        border-bottom: 2px solid var(--spice-section);
        white-space: nowrap;
    }
    .table-modern td {
        vertical-align: middle;
        padding: 1rem;
        font-size: 0.875rem;
        color: var(--spice-text);
        border-bottom: 1px solid var(--spice-section);
    }
    .table-modern tr:hover td { background-color: var(--spice-page); }

    /* --- User Avatar --- */
    .user-avatar-circle {
        width: 35px; height: 35px;
        background-color: var(--spice-selected); color: var(--spice-hover);
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-weight: 700; font-size: 14px;
        margin-right: 12px;
    }

    /* --- Status Badges --- */
    .badge-soft {
        padding: 5px 10px; border-radius: 6px; font-size: 0.75rem; font-weight: 600;
        display: inline-flex; align-items: center; gap: 5px;
    }
    .badge-active { background: #dcfce7; color: #166534; }
    .badge-inactive { background: #fee2e2; color: #991b1b; }
    .status-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }

    /* --- Action Buttons --- */
    .btn-icon {
        width: 32px; height: 32px;
        display: inline-flex; align-items: center; justify-content: center;
        border-radius: 8px; transition: all 0.2s; border: none; background: var(--spice-section); color: var(--spice-muted);
    }
    .btn-icon:hover { transform: translateY(-2px); }
    .btn-edit:hover { background: var(--spice-selected); color: var(--spice-hover); }
    .btn-toggle-on:hover { background: #fee2e2; color: #ef4444; }
    .btn-toggle-off:hover { background: #dcfce7; color: #16a34a; }
</style>
@endsection

@section('content')
<div class="container-fluid py-4">

    {{-- PAGE HEADER --}}
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1 fw-bold text-dark">
                <i data-feather="users" class="text-primary me-2"></i> Manage Users
            </h4>
            <p class="text-muted small mb-0">Your staff and their roles.@if($usage) {{ $usage['used'] }} of {{ $usage['limit'] }} staff accounts of your plan are in use.@endif</p>
        </div>
        <a href="{{ route('users.create') }}" class="btn btn-primary px-4 py-2 rounded-pill shadow-sm">
            <i data-feather="plus" class="me-1" style="width: 16px;"></i> Create User
        </a>
    </div>

    @include('backEnd.users.link')

    <div class="card card-modern">
        <div class="card-body">
            
            <table id="datatable-buttons" class="table table-modern w-100 dt-responsive nowrap">
                <thead>
                    <tr>
                        <th width="5%">#</th>
                        <th width="25%">User Name</th>
                        <th width="25%">Email Address</th>
                        <th width="15%">Role</th>
                        <th width="15%">Status</th>
                        <th width="15%" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($data as $key => $value)
                        
                        @php
                            $self = auth('admin')->id() === $value->id;
                            $changeable = in_array($value->id, $editable, true);
                        @endphp

                        <tr>
                            <td class="text-muted">{{ $loop->iteration }}</td>
                            
                            {{-- Name --}}
                            <td>
                                <div class="d-flex align-items-center">
                                    <img class="user-avatar-circle admin-profile-image" src="{{ $value->profileImageUrl() }}" alt="" width="38" height="38" loading="lazy">
                                    <span class="fw-bold text-dark">{{ $value->name }}</span>
                                </div>
                            </td>

                            {{-- Email --}}
                            <td>{{ $value->email }}</td>

                            {{-- Role --}}
                            <td>{{ $value->roles->pluck('name')->map(fn ($name) => $name === 'Admin' ? 'Admin (store owner)' : $name)->implode(', ') ?: ($value->id === 1 ? 'Admin (store owner)' : 'No role') }}</td>

                            {{-- Status --}}
                            <td>
                                @if($value->status == 1)
                                    <span class="badge-soft badge-active"><span class="status-dot"></span> Active</span>
                                @else
                                    <span class="badge-soft badge-inactive"><span class="status-dot"></span> Inactive</span>
                                @endif
                                @if(in_array($value->id, $waiting, true))
                                    <br><small class="text-muted">Link not used yet</small>
                                @endif
                            </td>

                            {{-- Actions --}}
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    
                                    {{-- Status Toggle --}}
                                    @if($changeable && auth('admin')->user()->can('staff.deactivate'))
                                    <form method="post" action="{{ $value->status == 1 ? route('users.inactive') : route('users.active') }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" value="{{ $value->id }}" name="hidden_id">
                                        <button type="submit" class="btn-icon {{ $value->status == 1 ? 'btn-toggle-on' : 'btn-toggle-off' }} change-confirm" 
                                                title="{{ $value->status == 1 ? 'Deactivate' : 'Activate' }}">
                                            <i data-feather="{{ $value->status == 1 ? 'thumbs-down' : 'thumbs-up' }}" style="width:14px;"></i>
                                        </button>
                                    </form>
                                    @endif

                                    {{-- Edit --}}
                                    @if(($changeable || ($self && ! $visiting)) && auth('admin')->user()->can('staff.edit'))
                                    <a href="{{ route('users.edit', $value->id) }}" class="btn-icon btn-edit" title="Edit">
                                        <i data-feather="edit-2" style="width:14px;"></i>
                                    </a>
                                    @endif

                                    {{-- Password link --}}
                                    @if($invites && $changeable && $value->status == 1 && app(\App\Access\AccessControl::class)->allowsRoute(auth('admin')->user(), 'users.link', false))
                                    <form method="post" action="{{ route('users.link') }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" value="{{ $value->id }}" name="hidden_id">
                                        <button type="submit" class="btn-icon btn-edit" title="Send password link" aria-label="Send {{ $value->name }} a password link">
                                            <i data-feather="key" style="width:14px;"></i>
                                        </button>
                                    </form>
                                    @endif

                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        </div>
    </div>
</div>
@endsection

@section('script')
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net/js/jquery.dataTables.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-bs5/js/dataTables.bootstrap5.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-responsive/js/dataTables.responsive.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-responsive-bs5/js/responsive.bootstrap5.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-buttons/js/dataTables.buttons.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-buttons-bs5/js/buttons.bootstrap5.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-buttons/js/buttons.html5.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-buttons/js/buttons.print.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/js/pages/datatables.init.js"></script>
@endsection
