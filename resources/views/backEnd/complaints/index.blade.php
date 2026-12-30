@extends('backEnd.layouts.master')
@section('title','Customer Complaints')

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
        margin: 0;
    }
    .customer-phone {
        font-size: 12px;
        color: var(--spice-muted);
    }

    /* Complaint Image */
    .complaint-img {
        width: 50px;
        height: 50px;
        border-radius: 8px;
        object-fit: cover;
        border: 1px solid var(--spice-border);
        padding: 2px;
        transition: transform 0.2s;
    }
    .complaint-img:hover { transform: scale(1.1); }

    /* Soft Badges */
    .badge-soft-warning { background-color: rgba(255, 188, 0, 0.18); color: #ffbc00; }
    .badge-soft-info { background-color: rgba(57, 175, 209, 0.18); color: #39afd1; }
    .badge-soft-success { background-color: rgba(10, 207, 151, 0.18); color: #0acf97; }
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
    .btn-delete:hover { background-color: rgba(250, 92, 124, 0.1); color: #fa5c7c; }
    .btn-update {
        background-color: var(--spice-primary);
        color: #fff;
        border: none;
        padding: 5px 10px;
        font-size: 12px;
        border-radius: 4px;
    }
    .btn-update:hover { background-color: #5b63c9; }
</style>
@endsection

@section('content')
<div class="container-fluid">
    
    <div class="row mb-3 mt-3">
        <div class="col-12">
            <div class="page-title-box">
                <h4 class="page-title" style="font-weight: 700; color: #2d3436;">Customer Complaints</h4>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <table id="datatable-buttons" class="table table-hover w-100 dt-responsive nowrap">
                        <thead>
                            <tr>
                                <th style="width: 50px;">SL</th>
                                <th>Ticket / Submitted</th>
                                <th>Order ID</th>
                                <th>Customer Info</th>
                                <th style="width: 25%;">Description</th>
                                <th>Image</th>
                                <th>Current Status</th>
                                <th style="width: 200px;">Update Status / Action</th>
                            </tr>
                        </thead>                
                        <tbody>
                            @forelse($complaints as $complaint)
                            <tr>
                                <td>{{ $loop->iteration }}</td>

                                <td>
                                    <span class="fw-bold text-primary">{{ $complaint->ticket_number ?? 'Legacy ticket' }}</span>
                                    <small class="d-block text-muted">{{ optional($complaint->created_at)->format('d M Y, h:i A') }}</small>
                                </td>
                                
                                <td>
                                    <span class="fw-bold text-primary">{{ $complaint->order_reference ?? $complaint->order_id ?? 'N/A' }}</span>
                                </td>

                                <td>
                                    <div class="d-flex flex-column">
                                        <span class="customer-name">{{ $complaint->name }}</span>
                                        <span class="customer-phone"><i class="fe-phone me-1"></i>{{ \App\Access\CustomerPhone::show($complaint->phone) }}</span>
                                        @if($complaint->email)
                                            <span class="customer-phone"><i class="fe-mail me-1"></i>{{ $complaint->email }}</span>
                                        @endif
                                    </div>
                                </td>

                                <td>
                                    <span class="text-muted" title="{{ $complaint->description }}">
                                        {{ \Illuminate\Support\Str::limit($complaint->description, 50) }}
                                    </span>
                                </td>

                                <td>
                                    @if($complaint->image)
                                        <a href="{{ route('backEnd.complaints.attachment', $complaint) }}" target="_blank" rel="noopener">
                                            <span class="badge bg-primary"><i class="fe-paperclip me-1"></i>View proof</span>
                                        </a>
                                    @else
                                        <span class="badge bg-light text-dark">No Image</span>
                                    @endif
                                </td>

                                <td>
                                    @if($complaint->status === 'pending')
                                        <span class="badge badge-pill badge-soft-warning">Pending</span>
                                    @elseif($complaint->status === 'processing')
                                        <span class="badge badge-pill badge-soft-info">Processing</span>
                                    @else
                                        <span class="badge badge-pill badge-soft-success">Resolved</span>
                                    @endif
                                </td>

                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        {{-- Update Status Form --}}
                                        <form action="{{ route('backEnd.complaints.status', $complaint->id) }}" method="POST" class="d-flex align-items-center gap-1">
                                            @csrf
                                            <select name="status" class="form-select form-select-sm" style="width: 110px; font-size: 12px;">
                                                <option value="pending" {{ $complaint->status == 'pending' ? 'selected' : '' }}>Pending</option>
                                                <option value="processing" {{ $complaint->status == 'processing' ? 'selected' : '' }}>Processing</option>
                                                <option value="resolved" {{ $complaint->status == 'resolved' ? 'selected' : '' }}>Resolved</option>
                                            </select>
                                            <button type="submit" class="action-btn btn-update change-confirm" title="Update">
                                                <i class="fe-check"></i>
                                            </button>
                                        </form>

                                        {{-- Delete Button --}}
                                        <form action="{{ route('backEnd.complaints.destroy', $complaint->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="action-btn btn-delete delete-confirm" title="Delete">
                                                <i class="fe-trash-2"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            {{-- Empty state usually handled by datatable, but safe to keep --}}
                            @endforelse
                        </tbody>
                    </table>
                    
                    <div class="mt-4">
                        {{ $complaints->links('pagination::bootstrap-4') }}
                    </div>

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
@endsection
