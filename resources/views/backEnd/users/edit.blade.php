@extends('backEnd.layouts.master')
@section('title','Users Edit')
@section('css')
<link href="{{asset('public/backEnd')}}/assets/libs/select2/css/select2.min.css" rel="stylesheet" type="text/css" />
@endsection
@section('content')
<div class="container-fluid">
    
    <!-- start page title -->
    <div class="row">
        <div class="col-12">
            <div class="page-title-box">
                <div class="page-title-right">
                    <a href="{{route('users.index')}}" class="btn btn-primary rounded-pill">Manage</a>
                </div>
                <h4 class="page-title">Users Edit</h4>
            </div>
    </div>       
    <!-- end page title --> 
   <div class="row">
    <div class="col-lg-12">
        <div class="card">
            <div class="card-body">
                <form action="{{route('users.update')}}" method="POST" class=row data-parsley-validate=""  enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" value="{{$edit_data->id}}" name="hidden_id">
                    @php($editingSelf = (int) auth('admin')->id() === (int) $edit_data->id)
                    @if($visiting)
                    <div class="col-12"><p><strong>{{ $edit_data->name }}</strong> ({{ $edit_data->email }}). While you are logged in as merchant you can change the role and permissions here. For a password link or to switch somebody off, use Accounts on the system admin panel.</p></div>
                    @else
                    <div class="col-sm-6">
                        <div class="form-group mb-3">
                            <label for="name" class="form-label">Name *</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name', $edit_data->name) }}" id="name" required="">
                            @error('name')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>
                    <!-- col-end -->
                    <div class="col-sm-6">
                        <div class="form-group mb-3">
                            <label for="email" class="form-label">Email *</label>
                            <input type="text" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email', $edit_data->email) }}"  id="email" required="">
                            @error('email')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>
                    <!-- col-end -->
                    @endif
                    @if(! $invites || $editingSelf)
                    <div class="col-sm-6">
                        <div class="form-group mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control @error('password') is-invalid @enderror" name="password" id="password" autocomplete="new-password" aria-describedby="password-help">
                            <small id="password-help" class="form-text">Leave blank if you do not want to change the password.</small>
                            @error('password')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>
                    <!-- col end -->
                    <div class="col-sm-6">
                        <div class="form-group mb-3">
                            <label for="password_confirmation" class="form-label">Confirm Password</label>
                            <input type="password" class="form-control @error('password_confirmation') is-invalid @enderror" name="password_confirmation" id="password_confirmation" autocomplete="new-password">
                            @error('password_confirmation')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>
                    @endif
                    <div class="col-sm-6">
                        <div class="form-group mb-3">
                            <label for="roles" class="form-label">Role</label>
                            <select id="roles" class="form-control select2-multiple" name="roles[]"
                                    data-toggle="select2" multiple data-placeholder="Choose a role" @disabled($editingSelf)>
                                @foreach ($roles as $role)
                                    <option value="{{ $role->name }}" @selected(in_array($role->name, (array) old('roles', $edit_data->roles->pluck('name')->all())))>
                                        {{ $role->name }}
                                    </option>
                                @endforeach
                            </select>
                            @if ($editingSelf)
                                <small class="form-text">Roles and account status are protected on your own account.</small>
                            @endif
                            @error('roles')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                            @error('roles.*')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <!-- col end -->
                    @unless($visiting)
                    <div class="col-sm-6 mb-3">
                        <div class="form-group">
                            <label for="image" class="form-label">Profile image</label>
                            <input type="file" data-image-purpose="profile" class="form-control @error('image') is-invalid @enderror" name="image" id="image" accept="image/jpeg,image/png,image/webp">
                            <img src="{{ $edit_data->profileImageUrl() }}" alt="Current profile image" class="rounded mt-2" width="70" height="70" style="object-fit: cover">
                            @error('image')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>
                    <!-- col end -->
                    @endunless
                    <div class="col-sm-6 mb-3">
                        <div class="form-group">
                            <label for="status" class="d-block">Status</label>
                            @php($statusLocked = $editingSelf || ! auth('admin')->user()->can('staff.deactivate'))
                            @unless ($statusLocked)
                                <input type="hidden" name="status" value="0">
                            @endunless
                            <label class="switch user-edit-status">
                                <input type="checkbox" id="status" role="switch" name="status" value="1"
                                       @checked(old('status', $edit_data->status)) @disabled($statusLocked)>
                                <span class="slider round" aria-hidden="true"></span>
                            </label>
                            @error('status')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>
                    <!-- col end -->
                    @unless($editingSelf)
                    <div class="col-12 mb-3">
                        <details @if($errors->has('permissions.*')) open @endif>
                            <summary class="form-label">Extra permissions for this person only (their role's permissions always count too)</summary>
                            <input type="hidden" name="permissions_sent" value="1">
                            @error('permissions.*')<div class="alert alert-danger mt-2">{{ $message }}</div>@enderror
                            <div class="mt-3"><x-admin.permission-checklist name="permissions" :offered="$offered" :checked="(array) old('permissions', $edit_data->permissions->pluck('name')->all())" /></div>
                        </details>
                    </div>
                    @endunless
                    <div>
                        <input type="submit" class="btn btn-primary" value="Save user">
                    </div>

                </form>

                @if($invites && ! $editingSelf && ! $visiting && (int) $edit_data->status === 1)
                <hr>
                <form action="{{ route('users.link') }}" method="POST">
                    @csrf
                    <input type="hidden" name="hidden_id" value="{{ $edit_data->id }}">
                    <p class="mb-2">Password lost? {{ $edit_data->name }} gets a link by email to choose a new one. The old password works until then.</p>
                    <button type="submit" class="btn btn-light border">Send password link</button>
                </form>
                @endif

            </div> <!-- end card-body-->
        </div> <!-- end card-->
    </div> <!-- end col-->
   </div>
</div>
@endsection


@section('script')
<script src="{{asset('public/backEnd/')}}/assets/libs/parsleyjs/parsley.min.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/js/pages/form-validation.init.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/libs/select2/js/select2.min.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/js/pages/form-advanced.init.js"></script>
@endsection
