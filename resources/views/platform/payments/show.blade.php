@extends('platform.layouts.app')
@section('title', 'Payment #'.$payment->id)

@php use App\Support\PanelFormat as Show; @endphp

@section('content')
<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-5">Store</dt><dd class="col-7">@can('platform.merchants.view')<a href="{{ route('platform.stores.subscription', $payment->merchant) }}">{{ $payment->merchant->name }}</a>@else{{ $payment->merchant->name }}@endcan</dd>
                    <dt class="col-5">Amount</dt><dd class="col-7">{{ Show::money($payment->amount) }}@if((float) $price > 0 && (float) $price !== (float) $payment->amount && $payment->status === 'pending')<br><span class="text-danger">The price is {{ Show::money($price) }}</span>@endif</dd>
                    <dt class="col-5">Method</dt><dd class="col-7">{{ $methods[$payment->method] ?? $payment->method }}</dd>
                    <dt class="col-5">Transaction ID</dt><dd class="col-7 text-break">{{ $payment->transaction_id ?? '-' }}</dd>
                    <dt class="col-5">Sent by</dt><dd class="col-7 text-break">{{ $payment->submitted_by ?? 'Recorded on this panel' }}<br><small class="text-muted">{{ Show::time($payment->created_at) }}</small></dd>
                    @if($payment->status !== 'pending')
                    <dt class="col-5">{{ $payment->status === 'approved' ? 'Approved' : 'Rejected' }}</dt><dd class="col-7">{{ Show::time($payment->decided_at) }}<br><small class="text-muted">{{ $decidedBy ?? 'Server command' }}</small></dd>
                    @endif
                    @if($payment->decision_note)<dt class="col-5">Note</dt><dd class="col-7 text-break">{{ $payment->decision_note }}</dd>@endif
                    @if($payment->subscription)<dt class="col-5">Paid for</dt><dd class="col-7">{{ Show::period($payment->subscription) }}</dd>@endif
                    <dt class="col-5">Store's end date now</dt><dd class="col-7 mb-0">{{ $status->period ? Show::day($status->coveredUntil) : 'No dates' }} <x-panel.state :status="$status" /></dd>
                </dl>
            </div>
        </div>
    </div>

    @if($payment->status !== 'approved')
    @can('platform.payments.approve')
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Approve</h2>
                <p>First check that the money arrived. Approving extends the store at once.</p>
                <form method="POST" action="{{ route('platform.payments.approve', $payment) }}">
                    @csrf
                    <div data-period-fields>
                        <x-panel.field name="ends" label="Extend" :options="['plan' => 'By '.$length] + (auth('platform')->user()->isAdmin() ? ['length' => 'By another length', 'date' => 'Until a date'] : [])" />
                        @if(auth('platform')->user()->isAdmin())
                        <div class="row" data-ends="length">
                            <x-panel.field group="col-6 mb-3" name="length_count" label="Number" type="number" min="1" max="1000" />
                            <x-panel.field group="col-6 mb-3" name="length_unit" label="Unit" value="month" :options="['day' => 'days', 'month' => 'months', 'year' => 'years']" />
                        </div>
                        <div data-ends="date"><x-panel.field name="ends_on" label="Last day" type="date" /></div>
                        @endif
                    </div>
                    <x-panel.field id="approve_note" name="note" label="Note (optional)" maxlength="500" help="The store owner can see it." />
                    <button type="submit" class="btn btn-primary">Approve payment</button>
                </form>
            </div>
        </div>
        @if($payment->status === 'pending')
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Reject</h2>
                <form method="POST" action="{{ route('platform.payments.reject', $payment) }}">
                    @csrf
                    <x-panel.field id="reject_note" name="note" label="Why?" required maxlength="500" help="The store owner sees this and can send the payment again." />
                    <button type="submit" class="btn btn-outline-danger">Reject payment</button>
                </form>
            </div>
        </div>
        @endif
    </div>
    @endcan
    @endif
</div>
@include('platform.partials.period-script')
@endsection
