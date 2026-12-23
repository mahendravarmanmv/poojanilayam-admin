{{-- One look for every status in the admin. Pass the saved status, or choose a tone yourself. --}}
@props(['value' => '', 'tone' => null, 'icon' => null])
@php
    $tone ??= match (strtolower((string) $value)) {
        'confirmed', 'completed', 'delivered', 'paid', 'success', 'successful', 'active', 'approved', 'published', 'processed', 'resolved', 'responded', 'available', 'issued' => 'success',
        'pending', 'pending_payment', 'awaiting_payment', 'processing', 'new', 'under_review', 'partial' => 'warning',
        'cancelled', 'failed', 'payment_failed', 'rejected', 'payment_review', 'payment_received_pending_resolution', 'blocked', 'unavailable', 'archived' => 'danger',
        'assigned', 'in_progress', 'dispatched', 'shipped', 'scheduled', 'open', 'accepted', 'rescheduled' => 'info',
        default => 'secondary',
    };
@endphp
<span {{ $attributes->class("badge rounded-pill bg-{$tone}-subtle text-{$tone}-emphasis") }}><i class="bi bi-{{ $icon ?? 'circle-fill' }} me-1 {{ $icon ? '' : 'pg-dot' }}"></i>{{ trim($slot) !== '' ? $slot : \Illuminate\Support\Str::headline((string) $value) }}</span>
