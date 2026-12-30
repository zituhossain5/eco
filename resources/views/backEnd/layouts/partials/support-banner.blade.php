{{-- Shown on every dashboard page while a system account is logged in as merchant. --}}
@if($supportVisit = app(\App\Platform\SupportSession::class)->current())
<div class="container-fluid pt-3">
    <div class="alert alert-danger mb-0 d-flex flex-wrap align-items-center justify-content-between gap-2" role="status">
        <span><strong>{{ $supportVisit->platformUser->name }}, you are logged in as merchant: {{ $supportVisit->merchant->name }}.</strong>
            Everything you save is logged. This ends at {{ $supportVisit->ends_at->timezone(config('platform.timezone'))->format('g:i A') }}.</span>
        <form method="POST" action="{{ route('admin.support.leave') }}">@csrf<button type="submit" class="btn btn-sm btn-light">Leave the store</button></form>
    </div>
</div>
@endif
