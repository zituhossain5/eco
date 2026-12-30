@extends('platform.layouts.app')
@php
    use App\Support\PanelFormat as Show;
    $store = $status->merchant;
    $free = auth('platform')->user()->isAdmin();
    $kinds = ['paid' => 'Paid', 'trial' => 'Trial', 'manual' => 'By hand', 'extension' => 'Corrected'];
@endphp

@section('content')
@include('platform.stores.tabs')

<div class="card">
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3 col-lg-2">End date</dt>
            <dd class="col-sm-9 col-lg-10">{{ $status->period ? Show::day($status->coveredUntil) : 'No dates' }}@if($status->daysLeft() !== null && $status->daysLeft() >= 0) ({{ $status->daysLeft() }} {{ $status->daysLeft() === 1 ? 'day' : 'days' }} left)@endif</dd>
            @if($status->period?->grace_days)<dt class="col-sm-3 col-lg-2">Extra days</dt><dd class="col-sm-9 col-lg-10">{{ $status->period->grace_days }}, so it closes after {{ Show::day($status->lastOpenDay()) }}</dd>@endif
            @if($status->nextStart)<dt class="col-sm-3 col-lg-2">Opens on</dt><dd class="col-sm-9 col-lg-10">{{ Show::day($status->nextStart) }}</dd>@endif
            <dt class="col-sm-3 col-lg-2">Plan</dt><dd class="col-sm-9 col-lg-10 mb-0">{{ $status->period?->plan?->name ?? 'Full access' }}</dd>
        </dl>
    </div>
</div>

<div class="row">
    @can('platform.subscriptions.manage')
    @foreach($changeable as $period)
    @php $again = (int) old('period') === $period->id; @endphp
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Change dates{{ $period->is($status->period) ? '' : ' of the next period' }}</h2>
                <p>Replaces the period {{ Show::period($period) }}. The old one stays in the history.</p>
                <form method="POST" action="{{ route('platform.stores.periods.update', [$store, $period]) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="period" value="{{ $period->id }}">
                    <div class="row">
                        <x-panel.field group="col-sm-6 mb-3" id="fix_starts_on_{{ $period->id }}" name="starts_on" label="First day" type="date" :value="$period->starts_on" :again="$again" required />
                        <x-panel.field group="col-sm-6 mb-3" id="fix_ends_on_{{ $period->id }}" name="ends_on" label="Last day" type="date" :value="$period->ends_on" :again="$again" :help="$free ? 'Empty means no end date.' : 'Not longer than the plan\'s normal length.'" />
                    </div>
                    <x-panel.field id="fix_grace_days_{{ $period->id }}" name="grace_days" label="Extra days after the end" type="number" min="0" max="365" :value="$period->grace_days" :again="$again" required />
                    <x-panel.field id="fix_reason_{{ $period->id }}" name="reason" label="Reason" :again="$again" required maxlength="500" />
                    <button type="submit" class="btn btn-primary">Change dates</button>
                </form>
            </div>
        </div>
    </div>
    @endforeach
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Add a period</h2>
                <p>Without a payment{{ $free ? ', for example a gift or a trial' : '' }}.</p>
                <form method="POST" action="{{ route('platform.stores.periods.store', $store) }}">
                    @csrf
                    @include('platform.partials.period-fields', ['start' => $nextStart, 'planText' => 'As long as the plan ('.($status->period?->plan?->length() ?? config('platform.subscription.default_length')).')', 'again' => old('period') === null])
                    <x-panel.field name="reason" label="Reason" :again="old('period') === null" required maxlength="500" />
                    <button type="submit" class="btn btn-light">Add period</button>
                </form>
            </div>
        </div>
    </div>
    @endcan

    @can('platform.payments.approve')
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 mt-0">Record a payment</h2>
                <p>Money you already received. It extends the store at once.</p>
                <form method="POST" action="{{ route('platform.stores.payments.store', $store) }}" data-confirm="Save this payment and extend the store?">
                    @csrf
                    <x-panel.field name="method" label="Method" :options="$methods" />
                    <x-panel.field name="amount" label="Amount (৳)" type="number" step="0.01" min="1" :value="(float) ($status->period?->plan?->price ?? $status->period?->price) ?: null" required />
                    <x-panel.field name="transaction_id" label="Transaction ID" maxlength="100" autocomplete="off" help="Not needed for cash." />
                    <x-panel.field name="note" label="Note (optional)" maxlength="500" help="The store owner can see it." />
                    <button type="submit" class="btn btn-primary">Save payment</button>
                </form>
            </div>
        </div>
    </div>
    @endcan
</div>

@if($payments !== null)
<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">Payments</h2>
        @include('platform.partials.payments', ['payments' => $payments, 'withStore' => false])
    </div>
</div>
@endif

<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">History of periods</h2>
        @if($periods->isEmpty())
        <p class="text-muted mb-0">No periods yet.</p>
        @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>#</th><th>Period</th><th>Plan</th><th class="text-end">Price</th><th>Kind</th><th>Reason</th><th>Made</th></tr></thead>
                <tbody>
                    @foreach($periods as $period)
                    <tr @class(['text-muted' => $period->replacedBy])>
                        <td>{{ $period->id }}</td>
                        <td class="text-nowrap">{{ Show::period($period) }}@if($period->grace_days) + {{ $period->grace_days }} extra days @endif @if($period->replacedBy)<br><small>replaced by #{{ $period->replacedBy->id }}</small>@endif</td>
                        <td>{{ $period->plan?->name ?? 'Full access' }}</td>
                        <td class="text-end text-nowrap">{{ Show::money($period->price) }}</td>
                        <td>{{ $kinds[$period->kind] }}</td>
                        <td class="text-break">{{ $period->reason }}</td>
                        <td class="text-nowrap">{{ Show::time($period->created_at) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>
@endsection
