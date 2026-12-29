{{-- The one-time password link, shown once to the store owner (App\Platform\StaffInvites). --}}
@if(session('link'))
<div class="card border border-warning">
    <div class="card-body">
        <label class="form-label" for="one-time-link">One-time link</label>
        <div class="input-group">
            <input type="text" class="form-control" id="one-time-link" value="{{ session('link') }}" readonly>
            <button type="button" class="btn btn-primary" id="copy-one-time-link">Copy</button>
        </div>
        <p class="form-text mb-0">Send it only to the person it is for. It works once, for {{ intdiv(\App\Platform\Invitations::HOURS, 24) }} days, and is not shown again.</p>
    </div>
</div>
<script>
    document.getElementById('copy-one-time-link').addEventListener('click', event => {
        const field = document.getElementById('one-time-link');
        field.select();
        // The clipboard needs https; the older way also works on a local copy.
        (navigator.clipboard ? navigator.clipboard.writeText(field.value) : Promise.resolve(document.execCommand('copy'))).then(() => { event.target.textContent = 'Copied'; });
    });
</script>
@endif
