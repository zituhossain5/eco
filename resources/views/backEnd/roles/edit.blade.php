@extends('backEnd.layouts.master')
@section('title','Edit Role')

@section('css')
<link href="{{asset('public/backEnd')}}/assets/libs/select2/css/select2.min.css" rel="stylesheet" type="text/css" />

<style>
    /* Premium Card */
    .card {
        border: none;
        box-shadow: 0 0 20px rgba(18, 38, 63, 0.03);
        border-radius: 12px;
        overflow: hidden;
    }
    .card-header {
        background: var(--spice-surface);
        border-bottom: 1px solid var(--spice-section);
        padding: 20px 25px;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
</style>
@endsection

@section('content')
<div class="container-fluid">
    
    <div class="row mb-3 mt-3">
        <div class="col-12 d-flex justify-content-between align-items-center">
            <div>
                <h4 class="page-title mb-0" style="font-weight: 700; color: #2d3436;">Edit Role</h4>
                <p class="text-muted font-size-13 mb-0">Modify role name and update permissions.</p>
            </div>
            <a href="{{route('roles.index')}}" class="btn btn-light rounded-pill border shadow-sm px-4">
                <i class="fe-arrow-left me-1"></i> Back to Roles
            </a>
        </div>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-12">
            <div class="card">
                <div class="card-body">
                    <form action="{{route('roles.update')}}" method="POST" data-parsley-validate>
                        @csrf
                        <input type="hidden" name="hidden_id" value="{{$edit_data->id}}">
                        
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="name" class="form-label">Role Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-lg @error('name') is-invalid @enderror" 
                                           name="name" value="{{ old('name', $edit_data->name) }}" id="name" required>
                                    @error('name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <hr style="border-color: #f1f5f7;">

                        <h5 class="text-uppercase text-muted font-size-14 fw-bold mb-3 mt-3">Permissions</h5>
                        @error('permission')<div class="alert alert-danger">{{ $message }}</div>@enderror
                        @error('permission.*')<div class="alert alert-danger">{{ $message }}</div>@enderror
                        <x-admin.permission-checklist :offered="$offered" :checked="(array) old('permission', $edit_data->permissions->pluck('name')->all())" />

                        <div class="row mt-4">
                            <div class="col-12 text-end">
                                <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm">
                                    <i class="fe-check-circle me-1"></i> Update Role
                                </button>
                            </div>
                        </div>

                    </form>
                </div> </div> </div> </div>
</div>
@endsection

@section('script')
<script src="{{asset('public/backEnd/')}}/assets/libs/parsleyjs/parsley.min.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/js/pages/form-validation.init.js"></script>
<script src="{{asset('public/backEnd/')}}/assets/libs/select2/js/select2.min.js"></script>
@endsection