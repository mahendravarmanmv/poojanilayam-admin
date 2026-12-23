{{-- Cancellation made by the customer from their website account, with the refund due. --}}
@php $cancellation = \App\Models\CustomerBookingCancellation::forBooking($cancellationType, (int) $cancellationBookingId); @endphp
@if ($cancellation)
    <div class="card border-0 shadow-sm rounded-4 mb-4 border-start border-4 border-danger" id="cancellation">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="h5 mb-0"><i class="bi bi-x-circle text-danger me-2"></i>Cancelled by the customer</h2>
            <span class="badge {{ $cancellation->refundBadge() }} rounded-pill">{{ \App\Models\CustomerBookingCancellation::REFUND_STATUSES[$cancellation->refund_status] ?? $cancellation->refund_status }}</span>
        </div>
        <div class="card-body">
            <div class="row g-3 small">
                <div class="col-6 col-md-3"><div class="text-body-secondary">Cancelled on</div><div class="fw-semibold">{{ $cancellation->cancelled_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} IST</div></div>
                <div class="col-6 col-md-3"><div class="text-body-secondary">Notice given</div><div class="fw-semibold">{{ number_format((float) $cancellation->hours_before, 1) }} hours before</div></div>
                <div class="col-6 col-md-3"><div class="text-body-secondary">Paid</div><div class="fw-semibold">₹{{ number_format((float) $cancellation->paid_amount, 2) }}</div></div>
                <div class="col-6 col-md-3"><div class="text-body-secondary">Refund due ({{ $cancellation->refund_percent }}%)</div><div class="fw-bold fs-6">₹{{ number_format((float) $cancellation->refund_amount, 2) }}</div></div>
                @if ($cancellation->reason)
                    <div class="col-12"><div class="text-body-secondary">Reason</div><div>{{ $cancellation->reason }}</div></div>
                @endif
                @if ($cancellation->refund_reference)
                    <div class="col-md-6"><div class="text-body-secondary">Refund reference</div><div class="fw-semibold text-break">{{ $cancellation->refund_reference }}</div></div>
                    <div class="col-md-6"><div class="text-body-secondary">Marked paid</div><div class="fw-semibold">{{ $cancellation->refund_processed_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} by {{ $cancellation->processedBy?->name ?? 'admin' }}</div></div>
                @endif
                @if ($cancellation->admin_remarks)
                    <div class="col-12"><div class="text-body-secondary">Admin remarks</div><div>{{ $cancellation->admin_remarks }}</div></div>
                @endif
            </div>

            @if ($cancellation->refund_status === \App\Models\CustomerBookingCancellation::REFUND_PENDING)
                <hr>
                <p class="small text-body-secondary mb-2"><i class="bi bi-info-circle me-1"></i>Issue the refund of <strong>₹{{ number_format((float) $cancellation->refund_amount, 2) }}</strong> from the PayU dashboard first (Cashfree for payments made before the switch to PayU), then record it here. The customer is notified in their account.</p>
                <form method="POST" action="{{ route('admin.cancellations.refunded', $cancellation) }}" class="row g-2 align-items-end">
                    @csrf
                    @method('PATCH')
                    <div class="col-md-4">
                        <label class="form-label mb-1" for="refund_reference_{{ $cancellation->id }}">Refund ID / bank ref.</label>
                        <input type="text" id="refund_reference_{{ $cancellation->id }}" name="refund_reference" maxlength="120" required class="form-control form-control-sm @error('refund_reference') is-invalid @enderror" value="{{ old('refund_reference') }}">
                        @error('refund_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-5">
                        <label class="form-label mb-1" for="admin_remarks_{{ $cancellation->id }}">Remarks (optional)</label>
                        <input type="text" id="admin_remarks_{{ $cancellation->id }}" name="admin_remarks" maxlength="1000" class="form-control form-control-sm" value="{{ old('admin_remarks') }}">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-success btn-sm w-100"><i class="bi bi-check2-circle me-1"></i>Mark refund paid</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
@endif