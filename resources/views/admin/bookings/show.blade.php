@extends('admin.layouts.app')
@section('title', 'Manage Booking ' . ($booking->booking_id ?? '#' . $booking->id))

@php
    $customer = $booking->customerProfile?->user;
    $poojaName = $booking->pooja?->name ?? $booking->templePooja?->name ?? 'Pooja';
    $statusLabel = fn ($s) => \App\Models\Booking::statusLabel($s);
    $statusClass = match ($booking->status) {
        'confirmed', 'assigned' => 'bg-success',
        'in_progress' => 'bg-info text-dark',
        'completed' => 'bg-primary',
        'cancelled', 'payment_failed' => 'bg-danger',
        default => 'bg-warning text-dark',
    };
    $payment = $booking->payments->firstWhere('payment_status', 'paid') ?? $booking->payments->first();
    $taxLines = is_array($booking->tax_details) ? $booking->tax_details : (json_decode((string) $booking->tax_details, true) ?: []);
    $time = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('h:i A') : null;
    $sankalpam = $booking->sankalpam;
@endphp

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <a href="{{ route('admin.bookings.index') }}" class="btn btn-sm btn-outline-secondary mb-2"><i class="bi bi-arrow-left"></i> Back to Bookings</a>
        <h1 class="h3 fw-bold mb-0">Booking {{ $booking->booking_id ?? '#' . $booking->id }}</h1>
        <div class="text-muted small">Booked {{ $booking->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} IST</div>
    </div>
    <span class="badge {{ $statusClass }} fs-6 px-3 py-2">{{ $statusLabel($booking->status) }}</span>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-8">
        @include('admin.cancellations._panel', ['cancellationType' => 'pooja', 'cancellationBookingId' => $booking->id])
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-body py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-info-circle me-2 text-primary"></i>Pooja &amp; Devotee</h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="text-muted small">Pooja</div>
                        <div class="fw-bold">{{ $poojaName }}</div>
                        @if($booking->pooja?->category)
                            <div class="small text-muted">{{ $booking->pooja->category->name }}</div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Package</div>
                        <div class="fw-bold">
                            {{ $booking->package_name ?: 'Standard' }}
                            @if($booking->package_includes_samagri)
                                <span class="badge bg-success-subtle text-success-emphasis border ms-1">With samagri</span>
                            @endif
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Muhurtham (IST)</div>
                        <div class="fw-bold">
                            {{ $booking->booking_date ? $booking->booking_date->format('D, d M Y') : 'Not set' }}
                            @if($booking->start_time)
                                &middot; {{ $time($booking->start_time) }}@if($booking->end_time) – {{ $time($booking->end_time) }}@endif
                            @endif
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Mode</div>
                        <div class="fw-bold">{{ ($booking->service_mode ?? 'offline') === 'online' ? 'Online' : 'In person' }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Devotee</div>
                        <div class="fw-bold">{{ $booking->devotee_name ?: ($customer->name ?? 'N/A') }}</div>
                        <div class="small">
                            @if($booking->devotee_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $booking->devotee_phone) }}">{{ $booking->devotee_phone }}</a>@endif
                            @if($booking->devotee_email)<span class="text-muted"> &middot; {{ $booking->devotee_email }}</span>@endif
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Customer account</div>
                        <div class="fw-bold">{{ $customer->name ?? 'Guest' }}</div>
                        <div class="small text-muted">{{ $customer->mobile ?? '' }}@if($customer?->email) &middot; {{ $customer->email }}@endif</div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted small">Prasadam delivery address</div>
                        @if($booking->address)
                            <div class="p-2 bg-light rounded small">
                                {{ $booking->address->recipient_name }}@if($booking->address->phone) ({{ $booking->address->phone }})@endif<br>
                                {{ collect([$booking->address->address_line_1, $booking->address->address_line_2, $booking->address->landmark, $booking->address->city, $booking->address->state, $booking->address->postal_code])->filter()->implode(', ') }}
                            </div>
                        @else
                            <div class="p-2 bg-light rounded small text-muted">No delivery address given.</div>
                        @endif
                    </div>
                    @if($booking->customer_notes)
                        <div class="col-12">
                            <div class="text-muted small">Special requests</div>
                            <div class="p-2 bg-light rounded small">{{ $booking->customer_notes }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-body py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-people me-2 text-primary"></i>Sankalpam</h6>
            </div>
            <div class="card-body">
                @if($sankalpam)
                    <div class="row g-3 mb-3 small">
                        <div class="col-sm-6 col-md-3"><div class="text-muted">Gotram</div><div class="fw-semibold">{{ $sankalpam->gotram ?: 'N/A' }}</div></div>
                        <div class="col-sm-6 col-md-3"><div class="text-muted">Nakshatram</div><div class="fw-semibold">{{ $sankalpam->nakshatram ?: 'N/A' }}</div></div>
                        <div class="col-sm-6 col-md-3"><div class="text-muted">Language</div><div class="fw-semibold">{{ $sankalpam->language?->name ?? 'N/A' }}</div></div>
                        <div class="col-sm-6 col-md-3"><div class="text-muted">Purpose</div><div class="fw-semibold">{{ $sankalpam->purpose_type ? \Illuminate\Support\Str::headline($sankalpam->purpose_type) : 'N/A' }}</div></div>
                        @if($sankalpam->purpose_details)
                            <div class="col-12"><div class="text-muted">Purpose details</div><div>{{ $sankalpam->purpose_details }}</div></div>
                        @endif
                        @if($sankalpam->special_instructions)
                            <div class="col-12"><div class="text-muted">Instructions for the pujari</div><div>{{ $sankalpam->special_instructions }}</div></div>
                        @endif
                    </div>
                    <h6 class="small fw-bold">Family members included</h6>
                    <ul class="list-group list-group-flush small">
                        @forelse($sankalpam->members as $member)
                            <li class="list-group-item d-flex justify-content-between px-0">
                                <span>{{ $member->name }}</span>
                                <span class="text-muted">{{ $member->relationship ? \Illuminate\Support\Str::headline($member->relationship) : 'Member' }}</span>
                            </li>
                        @empty
                            <li class="list-group-item px-0 text-muted">No family members added.</li>
                        @endforelse
                    </ul>
                @else
                    <p class="text-muted small mb-0">No sankalpam details were submitted for this booking.</p>
                @endif
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-body py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Status Timeline</h6>
            </div>
            <div class="card-body p-0">
                <ul class="list-group list-group-flush small">
                    @forelse($booking->statusHistories as $history)
                        <li class="list-group-item py-3">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <span class="fw-bold text-dark">
                                    {{ $history->from_status ? $statusLabel($history->from_status) . ' →' : '' }} {{ $statusLabel($history->to_status) }}
                                </span>
                                <span class="text-muted">{{ ($history->changed_at ?? $history->created_at)?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                            </div>
                            <div class="text-muted mt-1">
                                {{ $history->remarks }}
                                @if($history->changedByUser) <span class="fst-italic">by {{ $history->changedByUser->name }}</span>@endif
                            </div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted py-3">No status changes recorded yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-body py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-receipt me-2 text-primary"></i>Payment</h6>
            </div>
            <div class="card-body small">
                <div class="d-flex justify-content-between mb-1"><span>Dakshina ({{ $booking->package_name ?: 'Standard' }})</span><span>₹{{ number_format((float) $booking->pooja_amount, 2) }}</span></div>
                @if((float) $booking->discount_amount > 0)
                    <div class="d-flex justify-content-between mb-1 text-success"><span>Discount</span><span>− ₹{{ number_format((float) $booking->discount_amount, 2) }}</span></div>
                @endif
                @foreach($booking->extras as $extra)
                    <div class="d-flex justify-content-between mb-1"><span>{{ $extra->name }} × {{ $extra->quantity }}</span><span>₹{{ number_format((float) $extra->total_price, 2) }}</span></div>
                @endforeach
                @forelse($taxLines as $tax)
                    <div class="d-flex justify-content-between mb-1 text-muted"><span>{{ $tax['name'] ?? 'Tax' }}@php $rate = $tax['percentage'] ?? $tax['rate'] ?? null; @endphp @if($rate !== null)({{ rtrim(rtrim(number_format((float) $rate, 2), '0'), '.') }}%)@endif</span><span>₹{{ number_format((float) ($tax['amount'] ?? 0), 2) }}</span></div>
                @empty
                    @if((float) $booking->tax_amount > 0)
                        <div class="d-flex justify-content-between mb-1 text-muted"><span>Taxes</span><span>₹{{ number_format((float) $booking->tax_amount, 2) }}</span></div>
                    @endif
                @endforelse
                <hr class="my-2">
                <div class="d-flex justify-content-between fw-bold fs-6"><span>Total</span><span class="text-success">₹{{ number_format((float) $booking->total_amount, 2) }}</span></div>

                <div class="mt-3 p-2 bg-light rounded">
                    @if($payment)
                        <div class="d-flex justify-content-between"><span class="text-muted">Gateway</span><span class="fw-semibold">{{ ucfirst($payment->gateway) }}</span></div>
                        <div class="d-flex justify-content-between"><span class="text-muted">Status</span><span class="fw-semibold">{{ \Illuminate\Support\Str::headline($payment->payment_status) }}</span></div>
                        <div class="d-flex justify-content-between gap-2"><span class="text-muted">Order</span><span class="text-break text-end">{{ $payment->gateway_order_id }}</span></div>
                        @if($payment->gateway_payment_id)
                            <div class="d-flex justify-content-between gap-2"><span class="text-muted">Payment ID</span><span class="text-break text-end">{{ $payment->gateway_payment_id }}</span></div>
                        @endif
                        @if($payment->paid_at)
                            <div class="d-flex justify-content-between"><span class="text-muted">Paid</span><span>{{ $payment->paid_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</span></div>
                        @endif
                    @else
                        <span class="text-muted">No payment attempt yet.</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header bg-body py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-person-plus me-2 text-primary"></i>Assign / Reassign Pujari</h6>
            </div>
            <div class="card-body">
                @if($currentAssignment?->pujariProfile)
                    <div class="alert alert-success small py-2">
                        Assigned to <strong>{{ $currentAssignment->pujariProfile->display_name ?? $currentAssignment->pujariProfile->user?->name }}</strong>
                        @if($currentAssignment->assigned_at) on {{ $currentAssignment->assigned_at->timezone('Asia/Kolkata')->format('d M Y') }}@endif
                    </div>
                @endif
                @if(! $canAssign)
                    <p class="small text-muted mb-0">A priest can be assigned once the booking is confirmed.</p>
                    @error('pujari_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                @else
                <form action="{{ route('admin.bookings.assign', $booking) }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="pujari_id" class="form-label small fw-semibold">Approved priest</label>
                        <select name="pujari_id" id="pujari_id" class="form-select" required>
                            <option value="">Choose a pujari</option>
                            @foreach($availablePujaris as $pujari)
                                <option value="{{ $pujari->id }}" @selected(old('pujari_id', $currentAssignment?->pujari_profile_id) == $pujari->id)>
                                    {{ $pujari->display_name ?? $pujari->user->name ?? 'Pujari #' . $pujari->id }} ({{ $pujari->experience_years ?? 0 }} yrs)
                                </option>
                            @endforeach
                        </select>
                        @error('pujari_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="assign_notes" class="form-label small fw-semibold">Notes for the pujari</label>
                        <textarea name="notes" id="assign_notes" rows="3" class="form-control" maxlength="1000" placeholder="Special requirements, directions...">{{ old('notes', $currentAssignment?->response_remarks) }}</textarea>
                        <div class="form-text">For your team only. The devotee does not see these notes.</div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2-circle me-1"></i> Save Assignment</button>
                </form>
                @endif
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-body py-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-sliders me-2 text-primary"></i>Change Status</h6>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.bookings.status', $booking) }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="status" class="form-label small fw-semibold">New status</label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="">Now: {{ $statusLabel($booking->status) }}. Change to…</option>
                            @foreach($statuses as $st)
                                <option value="{{ $st }}" @selected(old('status') === $st)>{{ $statusLabel($st) }}</option>
                            @endforeach
                        </select>
                        @error('status')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="reason" class="form-label small fw-semibold">Reason</label>
                        <input type="text" name="reason" id="reason" class="form-control" maxlength="500" value="{{ old('reason') }}" placeholder="E.g. Customer asked to cancel by phone" required>
                        <div class="form-text">The devotee sees this in My Bookings.</div>
                        @error('reason')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <button type="submit" class="btn btn-warning w-100 text-dark fw-medium">Update Status</button>
                    <div class="form-text">Cancelling a paid booking frees its slot for other devotees. Refunds are handled separately in the gateway.</div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
