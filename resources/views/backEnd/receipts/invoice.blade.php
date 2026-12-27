@extends('backEnd.layouts.master')
@section('title', 'Receipt ' . $invoice)

@section('css')
@include('backEnd.receipts.styles')
<style>
body { background: #f4f6f9; }
.mi-actions { display: flex; gap: 8px; flex-wrap: wrap; justify-content: flex-end; margin-bottom: 12px; }
.mi-page { width: 100%; max-width: 100%; margin: 0 auto; }
.mi-page .mi-doc { margin-bottom: 24px; border: 1px solid #e5e5e5; border-radius: 2px; }
@media print {
    .navbar-custom, .left-side-menu, .right-bar, .rightbar-overlay, .footer, .mi-actions, .no-print { display: none !important; }
    .content-page, .content, #wrapper, .container-fluid { min-height: 0 !important; height: auto !important; overflow: visible !important; margin: 0 !important; padding: 0 !important; }
    .mi-page { display: block; width: 100%; max-width: 100%; margin: 0; }
    .mi-page .mi-doc { margin: 0; border: 0; border-radius: 0; }
}
@media (max-width: 575px) {
    .mi-doc { width: 100%; max-width: 80mm; }
}
</style>
@endsection

@section('content')
@php
    $downloadRoute = $manual ? 'admin.manual_orders.download' : 'admin.orders.download';
    $printRoute = $manual ? 'admin.manual_orders.print' : 'admin.orders.print';
@endphp

<div class="container-fluid">
    <div class="mi-actions no-print">
        <a href="{{ $manual ? route('admin.manual_orders.index') : route('admin.orders', 'all') }}" class="btn btn-light">Back</a>
        @if($manual && !$cancelled)
            <a href="{{ route('admin.manual_orders.edit', $order) }}" class="btn btn-outline-dark">Edit</a>
        @elseif(!$manual && !$cancelled && !$order->orderdetails->contains('kitten_pack_id', '>', 0))
            @can('orders.edit')
                <a href="{{ route('admin.order.edit', $order->invoice_id) }}" class="btn btn-outline-dark">Edit</a>
            @endcan
        @endif
        <a href="{{ route($downloadRoute, $order) }}" class="btn btn-primary">Download PDF</a>
        <a href="{{ route($printRoute, $order) }}" class="btn btn-outline-dark" target="_blank" rel="noopener">Print</a>
        @if($manual && !$cancelled)
            <form action="{{ route('admin.manual_orders.cancel', $order) }}" method="POST" onsubmit="return confirm('Cancel this manual order and release reserved stock?')">
                @csrf
                <button class="btn btn-outline-danger">Cancel Order</button>
            </form>
        @endif
    </div>

    <div class="mi-page">
        @include('backEnd.receipts.document')
    </div>
</div>
@endsection
