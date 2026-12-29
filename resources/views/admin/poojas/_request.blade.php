{{-- Shown above the form of a pooja that a priest asked for --}}
<div @class(['alert mb-4', 'alert-warning' => $pooja->status === 'pending', 'alert-secondary' => $pooja->status !== 'pending'])>
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
        <div>
            <strong>{{ $pooja->requestedBy?->display_name ?? 'A priest' }} asked for this pooja on {{ $pooja->created_at?->timezone('Asia/Kolkata')->format('d M Y') }}.</strong>
            Correct the name, choose a category, add a photo, then approve. The priest's own packages go live with it, and nothing in them changes.
            @if ($pooja->review_note)<div class="mt-1">Reason given: {{ $pooja->review_note }}</div>@endif
        </div>
        <button type="button" class="btn btn-primary flex-shrink-0" data-bs-toggle="modal" data-bs-target="#useExistingPooja"><i class="bi bi-link-45deg me-1"></i>It is already in the list</button>
    </div>
</div>
