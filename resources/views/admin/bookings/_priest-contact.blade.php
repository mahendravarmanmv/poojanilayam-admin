{{-- How to reach the priest of a booking; without an email they are never told by the system. --}}
<div class="small mb-3 text-break">
    @if (filter_var((string) $contact?->email, FILTER_VALIDATE_EMAIL))
        <div class="text-body-secondary"><i class="bi bi-envelope me-1"></i>{{ $contact->email }}</div>
    @else
        <div class="text-danger-emphasis"><i class="bi bi-envelope-x me-1"></i>No email saved. Please call this priest about the booking.</div>
    @endif
    @if ($contact?->mobile)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact->mobile) }}"><i class="bi bi-telephone me-1"></i>{{ $contact->mobile }}</a>@endif
</div>
