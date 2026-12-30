{{-- Coloured label with a store's state. Usage: <x-panel.state :status="$status" /> --}}
@props(['status'])
@php
    $color = match (true) {
        $status->isLocked() => 'danger',
        $status->isExpiringSoon(), $status->state === \App\Subscriptions\StoreState::Grace => 'warning',
        default => 'success',
    };
@endphp
<span class="badge bg-{{ $color }} {{ $color === 'warning' ? 'text-dark' : '' }}">{{ $status->isExpiringSoon() ? 'Expiring soon' : $status->state->label() }}</span>
