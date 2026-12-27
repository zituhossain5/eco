@extends('backEnd.layouts.master')
@php
    $editDistricts = collect($districts ?? []);
    $admEdDist = (int) old('district_id', $shippinginfo->district_id);
    $admEdThana = (int) old('thana_id', $shippinginfo->thana_id ?? $shippinginfo->upazila_id);
    $savedThanaName = $admEdDist === (int) $shippinginfo->district_id
        && $admEdThana === (int) ($shippinginfo->thana_id ?? $shippinginfo->upazila_id)
        ? ($shippinginfo->thana?->name ?? 'Saved Thana') : null;
    $canEditLocation = auth('admin')->user()->can('orders.edit_delivery');
    $rewardDiscount = (float) $order->reward_discount_amount;
    $orderDiscountInput = old('order_discount', $orderDiscount);
    $posPay = $order->payment;
    $posPayStatus = optional($posPay)->payment_status ?? ($order->payment_status ?? 'pending');
    $statusName = optional($order->status)->name ?? 'N/A';
@endphp
@section('title', 'Edit Order #' . $order->invoice_id)

@section('css')
<style>
    body { background: var(--spice-section); }
    .order-edit-shell { padding: 8px 0 28px; }

    .oe-page-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 16px;
    }
    .oe-page-header h4 {
        margin: 0;
        font-weight: 700;
        color: var(--spice-text);
        font-size: 1.35rem;
    }
    .oe-page-header .oe-sub {
        font-size: 13px;
        color: var(--spice-muted);
        margin-top: 2px;
    }
    .oe-header-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }

    .oe-card {
        background: var(--spice-surface);
        border-radius: 14px;
        border: 1px solid rgba(148, 163, 184, 0.28);
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
        margin-bottom: 16px;
        overflow: hidden;
    }
    .oe-card-head {
        padding: 14px 18px;
        border-bottom: 1px solid var(--spice-border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        background: linear-gradient(180deg, var(--spice-page) 0%, #fff 100%);
    }
    .oe-card-head h6 {
        margin: 0;
        font-size: 14px;
        font-weight: 700;
        color: var(--spice-text);
        letter-spacing: 0.02em;
    }
    .oe-card-head h6 i {
        color: var(--spice-primary);
        margin-right: 6px;
    }
    .oe-card-body { padding: 16px 18px; }

    .oe-badge-invoice {
        background: linear-gradient(135deg, var(--spice-hover), var(--spice-primary));
        color: #fff;
        font-size: 12px;
        font-weight: 600;
        padding: 5px 12px;
        border-radius: 999px;
    }
    .oe-badge-status {
        font-size: 11px;
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 999px;
        background: #fef3c7;
        color: #b45309;
    }

    .oe-section-label {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.1em;
        color: var(--spice-muted);
        font-weight: 700;
        margin-bottom: 10px;
    }

    .oe-cart-table thead { background: var(--spice-page); }
    .oe-cart-table th {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--spice-muted);
        font-weight: 600;
        border-bottom: 1px solid var(--spice-border);
        white-space: nowrap;
        padding: 10px 12px;
    }
    .oe-cart-table td {
        vertical-align: middle;
        padding: 10px 12px;
        font-size: 13px;
        color: var(--spice-text);
    }
    .oe-cart-table .oe-product-img {
        width: 44px;
        height: 44px;
        object-fit: cover;
        border-radius: 8px;
        border: 1px solid var(--spice-border);
    }
    .oe-cart-table .line-discount-input {
        width: 72px;
        border-radius: 6px;
        border: 1px solid var(--spice-border);
        padding: 4px 8px;
        font-size: 13px;
    }
    .oe-cart-table .oe-variant-select {
        min-width: 110px;
        max-width: 140px;
        font-size: 12px;
        padding: 4px 8px;
    }
    .oe-cart-table .btn-remove {
        width: 32px;
        height: 32px;
        padding: 0;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .oe-qty-control {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
    }
    .oe-qty-btn {
        width: 30px;
        height: 30px;
        border: 1px solid var(--spice-border);
        background: var(--spice-selected);
        color: var(--spice-hover);
        border-radius: 8px;
        font-weight: 700;
        line-height: 1;
        padding: 0;
        cursor: pointer;
    }
    .oe-qty-btn:hover {
        background: var(--spice-selected);
        border-color: #a5b4fc;
    }
    .oe-qty-input {
        width: 38px;
        text-align: center;
        border: 1px solid var(--spice-border);
        border-radius: 6px;
        font-weight: 600;
        font-size: 13px;
        background: var(--spice-surface);
    }

    .oe-form-label {
        font-size: 12px;
        font-weight: 600;
        color: var(--spice-muted);
        margin-bottom: 5px;
    }
    .oe-form-label i {
        color: var(--spice-muted);
        width: 16px;
        margin-right: 4px;
    }
    .oe-input-group .form-control,
    .oe-input-group .form-select {
        border-radius: 8px;
        border-color: var(--spice-border);
        font-size: 13px;
    }
    .oe-input-group .form-control:focus,
    .oe-input-group .form-select:focus {
        border-color: var(--spice-primary);
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
    }

    .oe-summary-row {
        display: flex;
        justify-content: space-between;
        gap: 8px;
        padding: 8px 0;
        font-size: 14px;
        color: var(--spice-muted);
        border: none;
    }
    .oe-summary-row.oe-summary-total {
        border-top: 2px dashed var(--spice-border);
        padding-top: 12px;
        font-size: 16px;
        font-weight: 700;
        color: var(--spice-text);
    }
    .oe-summary-total strong { color: #16a34a; }
    #sum-due { color: #dc2626; }

    .oe-payment-box {
        background: var(--spice-page);
        border: 1px solid var(--spice-border);
        border-radius: 10px;
        padding: 16px;
    }

    .btn-oe-primary {
        background: linear-gradient(135deg, var(--spice-hover), var(--spice-primary));
        border: none;
        color: #fff;
        font-weight: 600;
        padding: 10px 28px;
        border-radius: 999px;
        box-shadow: 0 10px 22px rgba(79, 70, 229, 0.35);
        transition: all 0.2s ease;
    }
    .btn-oe-primary:hover {
        color: #fff;
        transform: translateY(-1px);
        box-shadow: 0 14px 28px rgba(79, 70, 229, 0.45);
    }
    .btn-oe-outline {
        border-radius: 999px;
        font-size: 13px;
        font-weight: 600;
    }

    .oe-product-add .select2-container { width: 100% !important; }
    .oe-product-add .select2-container .select2-selection--single {
        height: 42px;
        border-radius: 10px;
        border-color: var(--spice-border);
        padding-top: 6px;
    }

    @media (min-width: 992px) {
        .oe-sidebar-sticky {
            position: sticky;
            top: 80px;
        }
    }
</style>
<link href="{{ asset('public/backEnd') }}/assets/libs/select2/css/select2.min.css" rel="stylesheet" type="text/css" />
<link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet" />
@endsection

@section('content')
<div class="container-fluid order-edit-shell">

    <div class="oe-page-header">
        <div>
            <h4>অর্ডার এডিট</h4>
            <div class="oe-sub">
                ইনভয়েস <strong>#{{ $order->invoice_id }}</strong>
                · স্ট্যাটাস: <span class="oe-badge-status">{{ $statusName }}</span>
            </div>
        </div>
        <div class="oe-header-actions">
            <a href="{{ route('admin.order.process', $order->invoice_id) }}" class="btn btn-sm btn-light btn-oe-outline">
                <i class="fas fa-arrow-left me-1"></i> প্রসেস পেজ
            </a>
            <a href="{{ $order->supportsWebsiteReceipt() && auth('admin')->user()->can('orders.view') ? route('admin.orders.invoice', $order) : route('admin.order.invoice', $order->invoice_id) }}" class="btn btn-sm btn-outline-primary btn-oe-outline" target="_blank" rel="noopener">
                <i class="fas fa-file-invoice me-1"></i> ইনভয়েস
            </a>
            <form method="get" action="{{ route('admin.order.cart_clear') }}" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger btn-oe-outline delete-confirm">
                    <i class="fas fa-trash-alt me-1"></i> কার্ট ক্লিয়ার
                </button>
            </form>
        </div>
    </div>

    @include('backEnd.order.partials.purpose_accounting', ['order' => $order])

    <form action="{{ route('admin.order.update') }}" method="POST" class="pos_form" id="order_edit_form" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="order_id" value="{{ $order->id }}">
        @foreach(['order_id', 'order_purpose', 'stock', 'district_id', 'thana_id', 'post_code'] as $key)
            @error($key)<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
        @endforeach

        <div class="row g-3">
            {{-- বাম: পণ্য ও কার্ট --}}
            <div class="col-lg-8">
                <div class="oe-card">
                    <div class="oe-card-head">
                        <h6><i class="fas fa-shopping-cart"></i> অর্ডার আইটেম</h6>
                        <span class="oe-badge-invoice">#{{ $order->invoice_id }}</span>
                    </div>
                    <div class="oe-card-body">
                        <div class="oe-product-add mb-3">
                            <label class="oe-form-label"><i class="fas fa-plus-circle"></i> পণ্য যোগ করুন</label>
                            <select id="cart_add" class="form-control select2">
                                <option value="">পণ্য খুঁজুন ও সিলেক্ট করুন...</option>
                                @foreach($products as $value)
                                    <option value="{{ $value->id }}">{{ $value->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover oe-cart-table mb-0">
                                <thead>
                                    <tr>
                                        <th style="width:56px;"></th>
                                        <th>পণ্য</th>
                                        <th>রঙ</th>
                                        <th>সাইজ</th>
                                        <th class="text-center">পরিমাণ</th>
                                        <th class="text-end">দাম</th>
                                        <th class="text-center" title="Total discount for this line">Line Discount</th>
                                        <th class="text-end">Line Total</th>
                                        <th style="width:48px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="cartTable">
                                    @include('backEnd.order.cart_table_rows_edit', ['cartinfo' => $cartinfo])
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- পেমেন্ট --}}
                <div class="oe-card">
                    <div class="oe-card-head">
                        <h6><i class="fas fa-credit-card"></i> পেমেন্ট তথ্য</h6>
                    </div>
                    <div class="oe-card-body oe-payment-box">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="oe-form-label">পেমেন্ট গেটওয়ে</label>
                                <input type="text" class="form-control" value="{{ ucfirst(optional($posPay)->payment_method ?? $order->payment_gateway ?? 'N/A') }}" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="oe-form-label">পেমেন্ট স্ট্যাটাস</label>
                                <div class="input-group">
                                    <select id="payment_status_{{ $order->id }}" class="form-select">
                                        <option value="pending" {{ $posPayStatus == 'pending' ? 'selected' : '' }}>Pending</option>
                                        <option value="paid" {{ $posPayStatus == 'paid' ? 'selected' : '' }}>Paid</option>
                                        <option value="partial" {{ $posPayStatus == 'partial' ? 'selected' : '' }}>Partial</option>
                                        <option value="unpaid" {{ $posPayStatus == 'unpaid' ? 'selected' : '' }}>Unpaid</option>
                                        <option value="failed" {{ $posPayStatus == 'failed' ? 'selected' : '' }}>Failed</option>
                                    </select>
                                    <button type="button" class="btn btn-success" onclick="updatePaymentStatus({{ $order->id }})">
                                        <i class="fa fa-check"></i> আপডেট
                                    </button>
                                </div>
                            </div>
                        </div>
                        @include('backEnd.order.partials.manual_payment_verify_box', ['payment' => $posPay])
                    </div>
                </div>
            </div>

            {{-- ডান: গ্রাহক + সারাংশ --}}
            <div class="col-lg-4">
                <div class="oe-sidebar-sticky">
                    <div class="oe-card">
                        <div class="oe-card-head">
                            <h6><i class="fas fa-user"></i> গ্রাহক ও ডেলিভারি</h6>
                        </div>
                        <div class="oe-card-body">
                            <div class="oe-input-group mb-3">
                                <label class="oe-form-label" for="name"><i class="fas fa-user"></i> নাম</label>
                                <input type="text" id="name" class="form-control" placeholder="গ্রাহকের নাম" name="name" value="{{ old('name', $shippinginfo->name) }}" required>
                            </div>
                            <div class="oe-input-group mb-3">
                                <label class="oe-form-label" for="phone"><i class="fas fa-phone"></i> মোবাইল</label>
                                @if(\App\Access\CustomerPhone::visible() || blank($shippinginfo->phone))
                                <input type="number" id="phone" class="form-control" placeholder="01XXXXXXXXX" name="phone" value="{{ old('phone', $shippinginfo->phone) }}" required>
                                @else
                                <input type="text" id="phone" class="form-control" name="phone" value="{{ \App\Access\CustomerPhone::mask($shippinginfo->phone) }}" readonly>
                                @endif
                            </div>
                            <div class="oe-section-label mt-2">ডেলিভারি লোকেশন</div>
                            <div class="row g-2">
                                <div class="col-12 col-md-5 oe-input-group mb-3 mb-md-0">
                                    <label class="oe-form-label" for="adm_edit_postcode">পোস্ট কোড</label>
                                    <input type="text" id="adm_edit_postcode" class="form-control" name="post_code" maxlength="20" placeholder="১xxxx" value="{{ old('post_code', $shippinginfo->post_code) }}" @disabled(!$canEditLocation)>
                                </div>
                                <div class="col-12 col-md-7 oe-input-group">
                                    <label class="oe-form-label" for="adm_edit_district">জেলা</label>
                                    <select id="adm_edit_district" class="form-select" name="district_id" @disabled(!$canEditLocation)>
                                        <option value="">জেলা নির্বাচন করুন</option>
                                        @foreach($editDistricts as $district)
                                            <option value="{{ $district->id }}" @selected($admEdDist === (int) $district->id)>
                                                {{ $district->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="oe-input-group mb-3 mt-2">
                                <label class="oe-form-label" for="adm_edit_thana">থানা</label>
                                <select id="adm_edit_thana" class="form-select" name="thana_id" disabled>
                                    <option value="">{{ $admEdDist ? 'থানা লোড হচ্ছে...' : 'আগে জেলা সিলেক্ট করুন' }}</option>
                                </select>
                            </div>

                            <div class="oe-input-group mb-3">
                                <label class="oe-form-label" for="address"><i class="fas fa-map-marker-alt"></i> সম্পূর্ণ ঠিকানা <span class="text-danger">*</span></label>
                                <textarea id="address" class="form-control" rows="2" placeholder="বিস্তারিত ঠিকানা" name="address" required>{{ old('address', $shippinginfo->address) }}</textarea>
                            </div>
                        </div>
                    </div>

                    @if(\App\Services\CourierDispatchService::hasWeightColumn())
                    <div class="oe-card">
                        <div class="oe-card-head">
                            <h6><i class="fas fa-box"></i> পার্সেল</h6>
                        </div>
                        <div class="oe-card-body">
                            @include('backEnd.order.partials.parcel_weight_box', ['order' => $order])
                        </div>
                    </div>
                    @endif

                    <div class="oe-card">
                        <div class="oe-card-head">
                            <h6><i class="fas fa-receipt"></i> অর্ডার সারাংশ</h6>
                        </div>
                        <div class="oe-card-body">
                            <div class="oe-input-group mb-3">
                                @include('backEnd.order.partials.delivery-charge', ['deliveryCharge' => $order->shipping_charge, 'deliveryRequired' => true])
                            </div>
                            <div class="oe-input-group mb-3">
                                <label for="order_discount">Order Discount</label>
                                <input type="number" id="order_discount" name="order_discount" min="0" step="0.01"
                                       value="{{ is_numeric($orderDiscountInput) ? $orderDiscountInput : '' }}" class="form-control @error('order_discount') is-invalid @enderror">
                                @error('order_discount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            @include('backEnd.order.partials.edit-totals', ['summaryRowClass' => 'oe-summary-row', 'grandTotalClass' => 'oe-summary-total'])

                            <div class="d-grid gap-2 mt-3">
                                <button type="submit" class="btn btn-oe-primary" id="order_edit_save">
                                    <i class="fas fa-save me-2"></i> অর্ডার আপডেট করুন
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@section('script')
@include('backEnd.partials.thana-loader')
@include('backEnd.order.partials.edit-totals-script')
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
<script src="{{ asset('public/backEnd/') }}/assets/libs/parsleyjs/parsley.min.js"></script>
<script src="{{ asset('public/backEnd/') }}/assets/js/pages/form-validation.init.js"></script>
<script src="{{ asset('public/backEnd/') }}/assets/libs/select2/js/select2.min.js"></script>
<script src="{{ asset('public/backEnd/') }}/assets/js/pages/form-advanced.init.js"></script>

<script>
function updatePaymentStatus(orderId) {
    var status = document.getElementById('payment_status_' + orderId).value;
    fetch('{{ route("admin.order.updatePaymentStatus") }}', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({ order_id: orderId, payment_status: status })
    })
    .then(function (res) { return res.json(); })
    .then(function (data) {
        if (data.status === 'success') {
            toastr.success(data.message, 'সফল');
            setTimeout(function () { window.location.reload(); }, 500);
        } else {
            toastr.error(data.message, 'ত্রুটি');
        }
    })
    .catch(function () {
        toastr.error('কিছু একটা ভুল হয়েছে!', 'ত্রুটি');
    });
}

$(document).ready(function () {
    $('.select2').select2({ placeholder: 'পণ্য খুঁজুন...', allowClear: true });
});

var oeDeliveryCharge = BgOrderTotals.deliveryCharge(false, updateEditTotals);

function updateEditTotals() {
    var subtotal = 0;
    var itemDiscount = 0;
    document.querySelectorAll('#cartTable tr[data-price]').forEach(function (row) {
        var price = Number(row.dataset.price);
        var quantity = Number(row.dataset.quantity);
        var input = row.querySelector('.line-discount-input');
        var line = BgOrderTotals.line(price, quantity, Number(input.value) || 0);
        input.max = line.subtotal.toFixed(2);
        subtotal += line.subtotal;
        itemDiscount += line.discount;
        row.querySelector('[data-line-amount]').textContent = BgOrderTotals.money(line.total);
    });
    var orderDiscount = Math.max(0, Number(document.getElementById('order_discount').value) || 0);
    BgOrderTotals.render(subtotal, itemDiscount, orderDiscount, oeDeliveryCharge.value(), @json($paymentState['paid']), @json($rewardDiscount), true);
}
function refreshCart(previousRowId, updatedRowId) {
    $.ajax({
        type: 'GET',
        url: '{{ route("admin.order.cart_content") }}?layout=edit',
        dataType: 'html',
        success: function (cartinfo) {
            // Quantity and variant requests refresh the rows while discounts stay in the form until save.
            var discounts = new Map();
            document.querySelectorAll('#cartTable .line-discount-input').forEach(function (input) {
                discounts.set(input.name, input.value);
            });
            if (previousRowId && updatedRowId && previousRowId !== updatedRowId) {
                var previous = 'line_discount[row_' + previousRowId + ']';
                var updated = 'line_discount[row_' + updatedRowId + ']';
                if (discounts.has(previous)) {
                    var discount = discounts.get(previous);
                    if (discounts.has(updated)) {
                        discount = ((Number(discount) || 0) + (Number(discounts.get(updated)) || 0)).toFixed(2);
                    }
                    discounts.set(updated, discount);
                }
            }
            $('#cartTable').html(cartinfo);
            document.querySelectorAll('#cartTable .line-discount-input').forEach(function (input) {
                if (discounts.has(input.name)) input.value = discounts.get(input.name);
            });
            updateEditTotals();
        }
    });
}

$('#cart_add').on('change', function () {
    var id = $(this).val();
    if (id) {
        $.ajax({
            cache: 'false',
            type: 'GET',
            data: { id: id },
            url: '{{ route("admin.order.cart_add") }}',
            dataType: 'json',
            success: function () {
                refreshCart();
                $('#cart_add').val(null).trigger('change');
            }
        });
    }
});

$(document).on('click', '.cart_remove', function (e) {
    e.preventDefault();
    var id = $(this).data('id');
    if (id) {
        $.ajax({
            cache: false,
            type: 'GET',
            data: { id: id },
            url: '{{ route("admin.order.cart_remove") }}',
            dataType: 'json',
            success: function () { refreshCart(); }
        });
    }
});

$(document).on('click', '.cart_increment', function (e) {
    e.preventDefault();
    var id = $(this).data('id');
    var qty = $(this).val();
    if (!id) return;
    $.ajax({
        cache: false,
        type: 'GET',
        data: { id: id, qty: qty },
        url: '{{ route("admin.order.cart_increment") }}',
        dataType: 'json',
        success: function () { refreshCart(); }
    });
});

$(document).on('click', '.cart_decrement', function (e) {
    e.preventDefault();
    var id = $(this).data('id');
    var qty = $(this).val();
    if (!id) return;
    $.ajax({
        cache: false,
        type: 'GET',
        data: { id: id, qty: qty },
        url: '{{ route("admin.order.cart_decrement") }}',
        dataType: 'json',
        success: function () { refreshCart(); }
    });
});

$(document).on('input', '.line-discount-input, #order_discount', updateEditTotals);

(function () {
    var district = document.getElementById('adm_edit_district');
    var thana = document.getElementById('adm_edit_thana');
    var submit = document.getElementById('order_edit_save');
    var canEdit = @json($canEditLocation);
    var loadCount = 0;

    function loadThanas(selected, savedName) {
        var load = ++loadCount;
        oeDeliveryCharge.selectArea(null);
        thana.required = canEdit && Boolean(district.value);
        submit.disabled = canEdit && Boolean(district.value);
        BgThanaLoader.load(thana, district.value, selected).then(function () {
            if (load !== loadCount) return;
            if (selected && savedName && !thana.value && district.value) {
                thana.add(new Option(savedName, selected, true, true));
            }
            thana.disabled = !canEdit || !district.value;
            submit.disabled = false;
            oeDeliveryCharge.selectArea(thana.options[thana.selectedIndex]);
        });
    }

    district.addEventListener('change', function () { loadThanas(null, null); });
    thana.addEventListener('change', function () { oeDeliveryCharge.selectArea(thana.options[thana.selectedIndex]); });
    loadThanas(@json($admEdThana ?: null), @json($savedThanaName));
}());

function admEditUpdateVariant(rowId, productId, sizeId, colorId) {
    var data = { id: rowId, product_id: productId, layout: 'edit' };
    if (sizeId !== undefined) data.size_id = sizeId;
    if (colorId !== undefined) data.color_id = colorId;
    $.ajax({
        cache: false,
        type: 'GET',
        data: data,
        url: '{{ route("admin.order.cart.update") }}',
        dataType: 'json',
        success: function (result) { refreshCart(rowId, result.row_id); }
    });
}

$(document).on('change', '.cart-size-selector', function () {
    admEditUpdateVariant($(this).data('id'), $(this).data('product-id'), $(this).val(), undefined);
});

$(document).on('change', '.cart-color-selector', function () {
    admEditUpdateVariant($(this).data('id'), $(this).data('product-id'), undefined, $(this).val());
});
</script>
@endsection
