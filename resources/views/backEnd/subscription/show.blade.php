@extends('backEnd.layouts.master')
@section('title', 'My Subscription')

@php
    $day = fn (?string $date) => $date ? \Carbon\Carbon::parse($date)->format('j M Y') : null;
    $money = fn ($amount) => '৳ '.number_format((float) $amount, fmod((float) $amount, 1) == 0.0 ? 0 : 2);
    $state = $status->state;
    $daysLeft = $status->daysLeft();
    $stateColor = match (true) {
        $status->isLocked() => 'danger',
        $status->isExpiringSoon(), $state === \App\Subscriptions\StoreState::Grace => 'warning',
        default => 'success',
    };
    $paymentLabels = ['pending' => ['Waiting for approval', 'warning'], 'approved' => ['Approved', 'success'], 'rejected' => ['Rejected', 'danger']];
    $payToLabels = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank'];
@endphp

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap align-items-center gap-2 py-3">
        <h1 class="h4 m-0">My Subscription</h1>
        <span class="badge bg-{{ $stateColor }} {{ $stateColor === 'warning' ? 'text-dark' : '' }}">{{ $state->label() }}</span>
    </div>

    <div class="card">
        <div class="card-body">
            <p class="mb-3">
                @switch($state)
                    @case(\App\Subscriptions\StoreState::Suspended)
                        Your store has been suspended. Please contact support. A payment alone does not open it again.
                        @break
                    @case(\App\Subscriptions\StoreState::Scheduled)
                        Your store opens on {{ $day($status->nextStart) }}.
                        @break
                    @case(\App\Subscriptions\StoreState::Expired)
                        Your subscription has ended and your shop is closed.{{ $status->isViewOnly() ? ' You can still look at your dashboard, but nothing can be saved.' : '' }} Nothing has been deleted. Renew to open it again.
                        @if($status->nextStart) The next period starts on {{ $day($status->nextStart) }}. @endif
                        @break
                    @case(\App\Subscriptions\StoreState::Grace)
                        Your subscription has ended. The store still works until {{ $day($status->lastOpenDay()) }} and then closes.
                        @break
                    @default
                        Your store is open.
                @endswitch
            </p>

            <dl class="row mb-0">
                <dt class="col-sm-3 col-lg-2">Plan</dt>
                <dd class="col-sm-9 col-lg-10">{{ $plan?->name ?? 'Full access' }}</dd>
                @if($status->period)
                <dt class="col-sm-3 col-lg-2">Start date</dt>
                <dd class="col-sm-9 col-lg-10">{{ $day($status->period->starts_on) }}</dd>
                @endif
                <dt class="col-sm-3 col-lg-2">End date</dt>
                <dd class="col-sm-9 col-lg-10">
                    @if($status->coveredUntil)
                        {{ $day($status->coveredUntil) }}
                        @if($daysLeft === 0) (ends today)
                        @elseif($daysLeft > 0) ({{ $daysLeft }} {{ $daysLeft === 1 ? 'day' : 'days' }} left)
                        @endif
                    @else
                        {{ $status->period ? 'No end date' : 'No dates set yet' }}
                    @endif
                </dd>
                @foreach(['staff' => 'Staff accounts', 'products' => 'Products'] as $what => $label)
                @isset($usage[$what])
                <dt class="col-sm-3 col-lg-2">{{ $label }}</dt>
                <dd class="col-sm-9 col-lg-10">{{ $usage[$what]['used'] }} of {{ $usage[$what]['limit'] }}@if($usage[$what]['used'] >= $usage[$what]['limit']) <span class="badge bg-warning text-dark">Full</span>@endif</dd>
                @endisset
                @endforeach
                @if($canPay && $price > 0)
                <dt class="col-sm-3 col-lg-2">{{ $status->isLocked() ? 'Amount due' : 'Next renewal' }}</dt>
                <dd class="col-sm-9 col-lg-10">{{ $money($price) }}{{ $plan ? ' for '.$plan->length() : '' }}</dd>
                @endif
            </dl>
        </div>
    </div>

    <div class="row">
        @if($canPay)
        <div class="col-lg-6">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">Renew</h2>
                    <p class="text-muted">Pay first, then send the details here. We check the payment and extend your store.</p>

                    @if($payTo)
                    <dl class="row">
                        @foreach($payTo as $method => $account)
                        <dt class="col-4 col-sm-3">{{ $payToLabels[$method] }}</dt>
                        <dd class="col-8 col-sm-9 text-break" style="white-space: pre-line">{{ $account }}</dd>
                        @endforeach
                    </dl>
                    @else
                    <p>Ask support where to send the money.</p>
                    @endif

                    <form method="POST" action="{{ route('admin.subscription.pay') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="method">How did you pay?</label>
                            <select name="method" id="method" @class(['form-select', 'is-invalid' => $errors->has('method')]) required>
                                @foreach($methods as $value => $label)
                                <option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('method')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="amount">Amount (৳)</label>
                            <input type="number" step="0.01" min="1" name="amount" id="amount" value="{{ old('amount', $price > 0 ? (float) $price : '') }}" @class(['form-control', 'is-invalid' => $errors->has('amount')]) required>
                            @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="transaction_id">Transaction ID</label>
                            <input type="text" name="transaction_id" id="transaction_id" maxlength="100" value="{{ old('transaction_id') }}" autocomplete="off" aria-describedby="transaction_help" @class(['form-control', 'is-invalid' => $errors->has('transaction_id')])>
                            @error('transaction_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text" id="transaction_help">From the bKash or Nagad message, or the bank slip number. Not needed for cash.</div>
                        </div>
                        <button type="submit" class="btn btn-primary">Send payment details</button>
                    </form>
                </div>
            </div>
        </div>
        @endif

        <div class="{{ $canPay ? 'col-lg-6' : 'col-12' }}">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">Payments</h2>
                    @if($payments->isEmpty())
                    <p class="text-muted mb-0">No payments yet.</p>
                    @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Date</th><th>Method</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach($payments as $payment)
                                <tr>
                                    <td class="text-nowrap">{{ $payment->created_at->format('j M Y') }}</td>
                                    <td>{{ $methods[$payment->method] ?? $payment->method }}@if($payment->transaction_id)<br><small class="text-muted text-break">{{ $payment->transaction_id }}</small>@endif</td>
                                    <td class="text-end text-nowrap">{{ $money($payment->amount) }}</td>
                                    <td>
                                        <span class="badge bg-{{ $paymentLabels[$payment->status][1] }} {{ $payment->status === 'pending' ? 'text-dark' : '' }}">{{ $paymentLabels[$payment->status][0] }}</span>
                                        @if($payment->subscription)<br><small class="text-muted">{{ $day($payment->subscription->starts_on) }} – {{ $day($payment->subscription->ends_on) ?? 'no end date' }}</small>@endif
                                        @if($payment->status === 'rejected' && $payment->decision_note)<br><small>{{ $payment->decision_note }}</small>@endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                </div>
            </div>

            @if($support)
            <div class="card">
                <div class="card-body">
                    <h2 class="h5 mt-0">Support</h2>
                    @isset($support['phone'])<p class="mb-1">Phone: <a href="tel:{{ preg_replace('/[^0-9+]/', '', $support['phone']) }}">{{ $support['phone'] }}</a></p>@endisset
                    @isset($support['email'])<p class="mb-0">Email: <a href="mailto:{{ $support['email'] }}">{{ $support['email'] }}</a></p>@endisset
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
