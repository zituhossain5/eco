@extends('platform.layouts.app')
@section('title', 'Overview')

@php use App\Support\PanelFormat as Show; @endphp

@section('content')
@if($waiting)
<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
    <span>{{ $waiting }} {{ $waiting === 1 ? 'payment is' : 'payments are' }} waiting for you.</span>
    <a href="{{ route('platform.payments.index') }}" class="btn btn-sm btn-primary ms-auto">Check payments</a>
</div>
@endif

@if($counts)
<h2 class="h5">Stores</h2>
<div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-4">
    @foreach($counts as $state => $count)
    <div class="col">
        <a href="{{ route('platform.stores.index', ['state' => $state]) }}" class="card h-100 mb-0 text-reset text-decoration-none">
            <span class="card-body"><span class="d-block h2 mt-0 mb-1">{{ $count }}</span><span class="text-muted">{{ $labels[$state] }}</span></span>
        </a>
    </div>
    @endforeach
</div>
@endif

@if($income)
<h2 class="h5">Income</h2>
<div class="row row-cols-2 row-cols-xl-4 g-3 mb-4">
    @foreach(['month' => 'This month', 'last_month' => 'Last month', 'year' => 'This year', 'total' => 'Since the start'] as $key => $label)
    <div class="col"><div class="card h-100 mb-0"><div class="card-body"><span class="d-block h3 mt-0 mb-1">{{ Show::money($income[$key]) }}</span><span class="text-muted">{{ $label }}</span></div></div></div>
    @endforeach
</div>
@endif

@if($endingSoon?->isNotEmpty())
<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">Ending soon</h2>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Store</th><th>State</th><th>End date</th></tr></thead>
                <tbody>
                    @foreach($endingSoon as $status)
                    <tr>
                        <td><a href="{{ route('platform.stores.show', $status->merchant) }}" class="fw-bold">{{ $status->merchant->name }}</a></td>
                        <td><x-panel.state :status="$status" /></td>
                        <td>{{ Show::day($status->coveredUntil) }}@if($status->lastOpenDay() !== $status->coveredUntil)<br><small class="text-muted">closes after {{ Show::day($status->lastOpenDay()) }}</small>@endif</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

@if($backups !== null)
<div class="card">
    <div class="card-body">
        <h2 class="h5 mt-0">Backups</h2>
        @unless(config('backups.drive.enabled'))
        <div class="alert alert-warning">Automatic backup is off. Set GOOGLE_DRIVE_BACKUP_ENABLED=true on the server.</div>
        @endunless
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Database</th><th>State</th><th>Last saved in Google Drive</th></tr></thead>
                <tbody>
                    @foreach($backups as $backup)
                    <tr data-backup>
                        <td>{{ $backup['name'] }}</td>
                        <td><span class="badge {{ $backup['late'] ? 'bg-danger' : 'bg-success' }}">{{ $backup['saved'] ? ($backup['late'] ? 'Late' : 'Saved') : 'Never saved' }}</span></td>
                        <td>{{ $backup['saved'] ? $backup['saved']->copy()->timezone(config('platform.timezone'))->format('d M Y, h:i A') : '—' }}@if($backup['problem'])<br><small class="text-danger">Last try failed: {{ $backup['problem'] }}</small>@endif</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

@if(! $counts && ! $income)
<p class="text-muted">Choose a page from the menu. A system admin decides what you can see.</p>
@endif
@endsection
