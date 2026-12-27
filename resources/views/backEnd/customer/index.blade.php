@extends('backEnd.layouts.master')
@section('title','Customer Manage')

@section('css')
<link href="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-bs5/css/dataTables.bootstrap5.min.css" rel="stylesheet" type="text/css" />
<link href="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-responsive-bs5/css/responsive.bootstrap5.min.css" rel="stylesheet" type="text/css" />
<link href="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-buttons-bs5/css/buttons.bootstrap5.min.css" rel="stylesheet" type="text/css" />
<link href="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-select-bs5/css/select.bootstrap5.min.css" rel="stylesheet" type="text/css" />

<style>
    /* Premium Card & Table */
    .card {
        border: none;
        box-shadow: 0 0 20px rgba(18, 38, 63, 0.03);
        border-radius: 12px;
        overflow: hidden;
    }
    .card-body { padding: 25px; }

    /* Table Styling */
    .table thead th {
        background-color: var(--spice-page);
        font-weight: 600;
        text-transform: uppercase;
        font-size: 11px;
        color: var(--spice-muted);
        letter-spacing: 0.5px;
        border-bottom: 1px solid var(--spice-section);
        padding: 12px 15px;
    }
    .table tbody td {
        vertical-align: middle;
        padding: 15px;
        border-bottom: 1px solid var(--spice-section);
        color: var(--spice-text);
        font-size: 14px;
    }

    /* Customer Info Styling */
    .customer-name {
        font-weight: 600;
        color: var(--spice-text);
        font-size: 14px;
    }
    .customer-contact {
        font-size: 12px;
        color: var(--spice-muted);
        display: block;
        margin-top: 2px;
    }

    /* Soft Badges */
    .badge-soft-success { background-color: rgba(10, 207, 151, 0.18); color: #0acf97; }
    .badge-soft-danger { background-color: rgba(250, 92, 124, 0.18); color: #fa5c7c; }
    .badge-soft-warning { background-color: rgba(255, 188, 0, 0.18); color: #b98900; }
    .badge-soft-info { background-color: rgba(57, 175, 209, 0.18); color: #2a8fad; }
    .badge-pill { padding: 5px 10px; border-radius: 50rem; font-weight: 500; font-size: 11px; }

    /* Action Buttons */
    .action-btn {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        color: var(--spice-muted);
        transition: all 0.2s;
        border: 1px solid transparent;
        background: var(--spice-page);
        cursor: pointer;
    }
    .action-btn:hover { background-color: var(--spice-section); color: var(--spice-text); }
    
    .btn-active:hover { background-color: rgba(10, 207, 151, 0.1); color: #0acf97; }
    .btn-inactive:hover { background-color: rgba(255, 188, 0, 0.1); color: #ffbc00; }
    .btn-view:hover { background-color: rgba(57, 175, 209, 0.1); color: #39afd1; }
    .btn-edit:hover { background-color: rgba(114, 124, 245, 0.1); color: var(--spice-primary); }
    
    /* Login as User Button */
    .btn-login-as {
        color: #ff5b5b;
        background-color: rgba(255, 91, 91, 0.1);
    }
    .btn-login-as:hover {
        background-color: #ff5b5b;
        color: #fff;
        box-shadow: 0 2px 6px rgba(255, 91, 91, 0.3);
    }

    .btn-delete {
        color: #fa5c7c;
        background-color: rgba(250, 92, 124, 0.1);
    }
    .btn-delete:hover {
        background-color: #fa5c7c;
        color: #fff;
        box-shadow: 0 2px 6px rgba(250, 92, 124, 0.3);
    }

    .btn-delete-all {
        font-size: 13px;
        font-weight: 600;
        padding: 8px 14px;
        border-radius: 8px;
        border: 1px solid rgba(250, 92, 124, 0.35);
        color: #fa5c7c;
        background: rgba(250, 92, 124, 0.08);
        transition: all 0.2s;
    }
    .btn-delete-all:hover {
        background: #fa5c7c;
        color: #fff;
        border-color: #fa5c7c;
    }

    /* Pagination */
    .custom-paginate { margin-top: 20px; text-align: right; }
</style>
@endsection

@section('content')
<div class="container-fluid">
    
    <div class="row mb-3 mt-3">
        <div class="col-12">
            <div class="page-title-box d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h4 class="page-title mb-1" style="font-weight: 700; color: #2d3436;">Customer List</h4>
                    <p class="text-muted font-size-13 mb-0">Manage your customers and their account status.</p>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                <a href="{{ route('customers.create') }}" class="btn btn-primary rounded-pill px-3">
                    <i class="fe-user-plus me-1"></i> Add Customer
                </a>
                @if($show_data->total() > 0)
                <form method="post" action="{{ route('customers.destroy-all') }}" id="form-delete-all-customers" class="mb-0">
                    @csrf
                    <input type="hidden" name="confirm" id="customer-delete-all-confirm" value="">
                    <button type="button" class="btn-delete-all" onclick="submitDeleteAllCustomers()">
                        <i class="fe-trash-2 me-1"></i> Delete All Customers
                    </button>
                </form>
                @endif
                </div>
            </div>
        </div>
    </div>

    @if(session('customer_duplicates'))
        @php $dup = session('customer_duplicates'); @endphp
        <div class="alert alert-warning">
            <i class="fe-alert-triangle me-1"></i>
            {{ $dup['customer'] }} shares a mobile number with:
            @foreach($dup['others'] as $other)
                <a href="{{ route('customers.edit', $other['id']) }}" class="alert-link">{{ $other['name'] }}{{ $other['manual'] ? ' (Manual)' : '' }}</a>@if(! $loop->last), @endif
            @endforeach
            — saved anyway; check it isn't the same person entered twice.
        </div>
    @endif

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <form method="GET" action="{{ route('customers.index') }}" class="row g-2 align-items-center mb-3">
                        <div class="col-md-5">
                            <input type="text" name="keyword" value="{{ $keyword }}" class="form-control" placeholder="Search name, mobile (any format) or email">
                        </div>
                        <div class="col-md-3">
                            <select name="source" class="form-select">
                                <option value="">All customers</option>
                                <option value="registered" @selected($source === 'registered')>Registered</option>
                                <option value="manual" @selected($source === 'manual')>Manual</option>
                            </select>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary"><i class="fe-search me-1"></i> Search</button>
                            @if($keyword !== '' || $source)
                                <a href="{{ route('customers.index') }}" class="btn btn-light">Clear</a>
                            @endif
                        </div>
                    </form>

                    {{-- AJAX WRAPPER START --}}
                    <div id="customer-table-wrapper">

                        <div class="table-responsive">
                            <table id="datatable-buttons" class="table table-hover w-100 dt-responsive nowrap">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;">SL</th>
                                        <th>Name</th>
                                        <th>Mobile</th>
                                        <th>Source</th>
                                        <th>Location</th>
                                        <th>Status</th>
                                        <th class="text-end" style="width: 220px;">Action</th>
                                    </tr>
                                </thead>                
                                <tbody>
                                    @foreach($show_data as $key=>$value)
                                    <tr>
                                        <td>{{ $show_data->firstItem() + $loop->index }}</td>

                                        <td>
                                            <span class="customer-name">{{ $value->name ?: '—' }}</span>
                                            @if($value->email)
                                                <span class="customer-contact"><i class="fe-mail me-1"></i> {{ $value->email }}</span>
                                            @endif
                                        </td>

                                        <td>
                                            @if($value->phone)
                                                <span class="text-dark"><i class="fe-phone me-1 text-muted"></i> {{ \App\Access\CustomerPhone::show($value->phone) }}</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>

                                        <td>
                                            @if($value->isManual())
                                                <span class="badge badge-pill badge-soft-warning">Manual</span>
                                            @else
                                                <span class="badge badge-pill badge-soft-info">Registered</span>
                                            @endif
                                        </td>

                                        <td>
                                            @php $place = collect([optional($value->district)->name, optional($value->thana)->name_bn ?: optional($value->thana)->name])->filter()->implode(' / '); @endphp
                                            <span class="customer-contact mt-0">{{ $place ?: '—' }}</span>
                                        </td>

                                        <td>
                                            @if($value->status=='active')
                                                <span class="badge badge-pill badge-soft-success">Active</span> 
                                            @else 
                                                <span class="badge badge-pill badge-soft-danger">{{ ucfirst($value->status) }}</span> 
                                            @endif
                                        </td>

                                        <td class="text-end">
                                            <div class="d-inline-flex gap-2">
                                                
                                                {{-- Status Toggle --}}
                                                @if($value->status == 'active')
                                                    <form method="post" action="{{route('customers.inactive')}}" class="d-inline"> 
                                                        @csrf
                                                        <input type="hidden" value="{{$value->id}}" name="hidden_id">        
                                                        <button type="submit" class="action-btn btn-inactive" title="Deactivate">
                                                            <i class="fe-thumbs-down"></i>
                                                        </button>
                                                    </form>
                                                @else
                                                    <form method="post" action="{{route('customers.active')}}" class="d-inline">
                                                        @csrf
                                                        <input type="hidden" value="{{$value->id}}" name="hidden_id">        
                                                        <button type="submit" class="action-btn btn-active" title="Activate">
                                                            <i class="fe-thumbs-up"></i>
                                                        </button>
                                                    </form>
                                                @endif

                                                {{-- Edit --}}
                                                <a href="{{route('customers.edit',$value->id)}}" class="action-btn btn-edit" title="Edit Info">
                                                    <i class="fe-edit"></i>
                                                </a>

                                                {{-- View Profile --}}
                                                <a href="{{route('customers.profile',['id'=>$value->id])}}" class="action-btn btn-view" title="View Profile">
                                                    <i class="fe-eye"></i>
                                                </a>

                                                {{-- Login As User (Admin Log) — manual customers have no account --}}
                                                @unless($value->isManual())
                                                <form method="post" action="{{route('customers.adminlog')}}" class="d-inline" target="_blank">
                                                    @csrf
                                                    <input type="hidden" value="{{$value->id}}" name="hidden_id">
                                                    <button type="submit" class="action-btn btn-login-as" title="Login as User">
                                                        <i class="fe-log-in"></i>
                                                    </button>
                                                </form>
                                                @endunless

                                                <form method="post" action="{{ route('customers.destroy', $value->id) }}" class="d-inline"
                                                      onsubmit="return confirm('এই কাস্টমার মুছে ফেলবেন? অর্ডার রেকর্ড থাকলেও কাস্টমার অ্যাকাউন্ট মুছে যাবে।');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="action-btn btn-delete" title="Delete Customer">
                                                        <i class="fe-trash-2"></i>
                                                    </button>
                                                </form>

                                            </div>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="custom-paginate">
                            {{ $show_data->links('pagination::bootstrap-4') }}
                        </div>

                    </div>
                    {{-- AJAX WRAPPER END --}}

                </div> </div> </div></div>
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
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-buttons/js/buttons.flash.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-buttons/js/buttons.print.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-keytable/js/dataTables.keyTable.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/datatables.net-select/js/dataTables.select.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/pdfmake/build/pdfmake.min.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/libs/pdfmake/build/vfs_fonts.js"></script>
<script src="{{asset('/public/backEnd/')}}/assets/js/pages/datatables.init.js"></script>

{{-- AJAX Pagination Script --}}
<script>
function submitDeleteAllCustomers() {
    var text = prompt('সকল কাস্টমার মুছতে DELETE লিখুন:');
    if (text !== 'DELETE') {
        if (text !== null) {
            alert('ভুল টেক্সট। কাজটি বাতিল হয়েছে।');
        }
        return;
    }
    if (!confirm('সতর্কতা! সকল কাস্টমার চিরতরে মুছে যাবে। চালিয়ে যাবেন?')) {
        return;
    }
    document.getElementById('customer-delete-all-confirm').value = 'DELETE';
    document.getElementById('form-delete-all-customers').submit();
}

$(document).on('click', '.custom-paginate a', function (e) {
    e.preventDefault();
    let url = $(this).attr('href');
    
    // Add visual loading indicator
    $('#customer-table-wrapper').css('opacity','0.5');

    $.get(url, function (response) {
        let html = $(response).find('#customer-table-wrapper').html();
        $('#customer-table-wrapper').html(html);
    }).always(function () {
        $('#customer-table-wrapper').css('opacity','1');
    });
});
</script>
@endsection