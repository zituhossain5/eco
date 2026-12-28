{{-- Payments table. $payments, $withStore, $methods --}}
@php
    use App\Support\PanelFormat as Show;
    $labels = ['pending' => ['Waiting', 'warning text-dark'], 'approved' => ['Approved', 'success'], 'rejected' => ['Rejected', 'danger']];
@endphp
@if($payments->isEmpty())
<p class="text-muted mb-0">No payments.</p>
@else
<div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Date</th>@if($withStore)<th>Store</th>@endif<th>Method</th><th class="text-end">Amount</th><th>Status</th><th><span class="visually-hidden">Open</span></th></tr></thead>
        <tbody>
            @foreach($payments as $payment)
            <tr>
                <td class="text-nowrap">{{ Show::time($payment->created_at) }}</td>
                @if($withStore)<td>{{ $payment->merchant->name }}</td>@endif
                <td>{{ $methods[$payment->method] ?? $payment->method }}@if($payment->transaction_id)<br><small class="text-muted text-break">{{ $payment->transaction_id }}</small>@endif</td>
                <td class="text-end text-nowrap">{{ Show::money($payment->amount) }}</td>
                <td><span class="badge bg-{{ $labels[$payment->status][1] }}">{{ $labels[$payment->status][0] }}</span>@if($payment->decision_note)<br><small class="text-break">{{ $payment->decision_note }}</small>@endif</td>
                <td class="text-end">@if(Route::has('platform.payments.show'))<a href="{{ route('platform.payments.show', $payment) }}" class="btn btn-sm btn-light">{{ $payment->status === 'pending' ? 'Check' : 'View' }}</a>@endif</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
