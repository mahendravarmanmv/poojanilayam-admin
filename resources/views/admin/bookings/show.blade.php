@extends('admin.layouts.app')
@section('title', 'Booking ' . ($booking->booking_id ?? '#' . $booking->id))

@section('content')
@php
    $customer = $booking->customerProfile?->user;
    $poojaName = $booking->pooja?->name ?? $booking->templePooja?->name ?? 'Pooja';
    $statusLabel = fn ($s) => \App\Models\Booking::statusLabel($s);
    $payment = $booking->payments->firstWhere('payment_status', 'paid') ?? $booking->payments->first();
    $taxLines = is_array($booking->tax_details) ? $booking->tax_details : (json_decode((string) $booking->tax_details, true) ?: []);
    $time = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->format('h:i A') : null;
    $sankalpam = $booking->sankalpam;
    $phone = $booking->devotee_phone ?: $customer?->mobile;
@endphp
<x-page-head :title="$booking->booking_id ?? '#' . $booking->id" :text="'Booked ' . $booking->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A')" :back="route('admin.bookings.index')" back-text="Back to pooja bookings">
    <x-slot:badge><x-status :value="$booking->status">{{ $statusLabel($booking->status) }}</x-status></x-slot:badge>
    @if ($phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="btn btn-outline-primary"><i class="bi bi-telephone me-1"></i> Call devotee</a>@endif
</x-page-head>

<div class="row g-3">
    <div class="col-12 col-lg-8 d-flex flex-column gap-3">
        @include('admin.cancellations._panel', ['cancellationType' => 'pooja', 'cancellationBookingId' => $booking->id])

        <x-panel title="Pooja and devotee" icon="flower1">
            <div class="row g-3 g-md-4">
                <x-detail class="col-12 col-sm-6" label="Pooja">{{ $poojaName }}@if ($booking->pooja?->category)<span class="d-block small fw-normal text-body-secondary">{{ $booking->pooja->category->name }}</span>@endif</x-detail>
                <x-detail class="col-12 col-sm-6" label="Package">{{ $booking->package_name ?: 'Standard' }}@if ($booking->package_includes_samagri) <x-status tone="success" icon="check2">With samagri</x-status>@endif</x-detail>
                <x-detail class="col-12 col-sm-6" label="Date and time">{{ $booking->booking_date?->format('D, d M Y') ?? 'Not set' }}@if ($booking->start_time)<span class="d-block">{{ $time($booking->start_time) }}{{ $booking->end_time ? ' to ' . $time($booking->end_time) : '' }}</span>@endif</x-detail>
                <x-detail class="col-12 col-sm-6" label="How" :value="$booking->serviceModeLabel()" />
                <x-detail class="col-12 col-sm-6" label="Devotee">{{ $booking->devotee_name ?: ($customer->name ?? '-') }}<span class="d-block small fw-normal">@if ($booking->devotee_phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $booking->devotee_phone) }}">{{ $booking->devotee_phone }}</a>@endif @if ($booking->devotee_email)<span class="d-block text-body-secondary">{{ $booking->devotee_email }}</span>@endif</span></x-detail>
                <x-detail class="col-12 col-sm-6" label="Customer account">@if ($customer)<a href="{{ route('admin.customers.show', $customer->id) }}">{{ $customer->name }}</a><span class="d-block small fw-normal text-body-secondary">{{ $customer->mobile }}@if ($customer->email)<span class="d-block">{{ $customer->email }}</span>@endif</span>@else Guest @endif</x-detail>
                <x-detail class="col-12" label="Prasadam delivery address">
                    @if ($booking->address)
                        {{ $booking->address->recipient_name }}{{ $booking->address->phone ? ' (' . $booking->address->phone . ')' : '' }}
                        <span class="d-block fw-normal">{{ collect([$booking->address->address_line_1, $booking->address->address_line_2, $booking->address->landmark, $booking->address->city, $booking->address->state, $booking->address->postal_code])->filter()->implode(', ') }}</span>
                    @else
                        <span class="fw-normal text-body-secondary">No delivery address given.</span>
                    @endif
                </x-detail>
                @if ($booking->customer_notes)<x-detail class="col-12" label="Special requests" :value="$booking->customer_notes" />@endif
            </div>
        </x-panel>

        <x-panel title="Sankalpam" icon="people">
            @if ($sankalpam)
                <div class="row g-3 mb-4">
                    <x-detail class="col-6 col-md-3" label="Gotram" :value="$sankalpam->gotram" />
                    <x-detail class="col-6 col-md-3" label="Nakshatram" :value="$sankalpam->nakshatram" />
                    <x-detail class="col-6 col-md-3" label="Language" :value="$sankalpam->language?->name" />
                    <x-detail class="col-6 col-md-3" label="Purpose" :value="$sankalpam->purpose_type ? \Illuminate\Support\Str::headline($sankalpam->purpose_type) : null" />
                    @if ($sankalpam->purpose_details)<x-detail class="col-12" label="Purpose details" :value="$sankalpam->purpose_details" />@endif
                    @if ($sankalpam->special_instructions)<x-detail class="col-12" label="Instructions for the priest" :value="$sankalpam->special_instructions" />@endif
                </div>
                <h3 class="h6">Family members</h3>
                <div class="d-flex flex-wrap gap-2">
                    @forelse ($sankalpam->members as $member)
                        <span class="bg-body-tertiary rounded-3 px-3 py-2"><span class="fw-semibold">{{ $member->name }}</span> <span class="small text-body-secondary">{{ $member->relationship ? \Illuminate\Support\Str::headline($member->relationship) : 'Member' }}</span></span>
                    @empty
                        <span class="text-body-secondary">No family members added.</span>
                    @endforelse
                </div>
            @else
                <p class="text-body-secondary mb-0">No sankalpam details were given for this booking.</p>
            @endif
        </x-panel>

        <x-panel title="History" icon="clock-history">
            @if ($booking->statusHistories->isEmpty())
                <p class="text-body-secondary mb-0">No status changes recorded yet.</p>
            @else
                <ul class="list-unstyled pg-timeline mb-0">
                    @foreach ($booking->statusHistories as $history)
                        <li>
                            <div class="fw-semibold">{{ $statusLabel($history->to_status) }}</div>
                            @if ($history->remarks)<div>{{ $history->remarks }}</div>@endif
                            <div class="small text-body-secondary"><x-time :at="$history->changed_at ?? $history->created_at" />{{ $history->changedByUser ? ', by ' . $history->changedByUser->name : '' }}</div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-panel>
    </div>

    <div class="col-12 col-lg-4 d-flex flex-column gap-3">
        <x-panel title="Priest" icon="person-check">
            @if ($currentAssignment?->pujariProfile)
                <div class="d-flex align-items-center gap-3 bg-success-subtle rounded-3 p-3 mb-3">
                    <i class="bi bi-person-check-fill fs-4 text-success-emphasis"></i>
                    <div><div class="fw-semibold">{{ $currentAssignment->pujariProfile->display_name ?? $currentAssignment->pujariProfile->user?->name }}</div>@if ($currentAssignment->assigned_at)<div class="small text-body-secondary">Assigned {{ $currentAssignment->assigned_by_user_id ? '' : 'by the website ' }}<x-time :at="$currentAssignment->assigned_at" format="d M Y" /></div>@endif</div>
                </div>
                @include('admin.bookings._priest-contact', ['contact' => $currentAssignment->pujariProfile->user])
            @endif
            @if ($requestedPriest)
                <p>The devotee asked for <span class="fw-semibold">{{ $requestedPriest->display_name }}</span>.</p>
            @endif
            @if (! $canAssign)
                <p class="text-body-secondary mb-0">A priest can be assigned once the booking is confirmed.</p>
                @error('pujari_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            @else
                <form action="{{ route('admin.bookings.assign', $booking) }}" method="POST">
                    @csrf
                    <label for="pujari_id" class="form-label">{{ $currentAssignment ? 'Change priest' : 'Choose a priest' }}</label>
                    <select name="pujari_id" id="pujari_id" class="form-select @error('pujari_id') is-invalid @enderror" required>
                        <option value="">Choose a priest</option>
                        @foreach ($priestGroups as $group => $pujaris)
                        @continue($pujaris->isEmpty())
                        <optgroup label="{{ $group }}">
                        @foreach ($pujaris as $pujari)
                            <option value="{{ $pujari->id }}" @selected(old('pujari_id', $currentAssignment?->pujari_profile_id ?? $requestedPriest?->id) == $pujari->id)>{{ $pujari->display_name ?? $pujari->user->name ?? 'Priest #' . $pujari->id }} ({{ $pujari->experience_years ?? 0 }} years{{ in_array($pujari->id, $busyPriestIds, true) ? ', already booked at this time' : '' }})</option>
                        @endforeach
                        </optgroup>
                        @endforeach
                    </select>
                    @error('pujari_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <label for="assign_notes" class="form-label mt-3">Notes</label>
                    <textarea name="notes" id="assign_notes" rows="2" class="form-control" maxlength="1000" placeholder="Special needs, directions">{{ old('notes', $currentAssignment?->response_remarks) }}</textarea>
                    <div class="form-text">For your team only. The devotee does not see these notes.</div>
                    <button type="submit" class="btn btn-primary w-100 mt-3">Save priest</button>
                </form>
            @endif
        </x-panel>

        @include('admin.bookings._meeting', ['meetingBooking' => $booking, 'meetingAction' => route('admin.bookings.meeting', $booking)])

        <x-panel title="Payment" icon="receipt">
            <div class="d-flex justify-content-between gap-3 mb-2"><span>{{ $booking->package_name ?: 'Standard' }} package</span><span class="text-nowrap">₹{{ number_format((float) $booking->pooja_amount, 2) }}</span></div>
            @if ((float) $booking->discount_amount > 0)<div class="d-flex justify-content-between gap-3 mb-2 text-success-emphasis"><span>Discount</span><span class="text-nowrap">- ₹{{ number_format((float) $booking->discount_amount, 2) }}</span></div>@endif
            @foreach ($booking->extras as $extra)
                <div class="d-flex justify-content-between gap-3 mb-2"><span>{{ $extra->name }} × {{ $extra->quantity }}</span><span class="text-nowrap">₹{{ number_format((float) $extra->total_price, 2) }}</span></div>
            @endforeach
            @forelse ($taxLines as $tax)
                @php $rate = $tax['percentage'] ?? $tax['rate'] ?? null; @endphp
                <div class="d-flex justify-content-between gap-3 mb-2 text-body-secondary"><span>{{ $tax['name'] ?? 'Tax' }}{{ $rate !== null ? ' (' . rtrim(rtrim(number_format((float) $rate, 2), '0'), '.') . '%)' : '' }}</span><span class="text-nowrap">₹{{ number_format((float) ($tax['amount'] ?? 0), 2) }}</span></div>
            @empty
                @if ((float) $booking->tax_amount > 0)<div class="d-flex justify-content-between gap-3 mb-2 text-body-secondary"><span>Taxes</span><span class="text-nowrap">₹{{ number_format((float) $booking->tax_amount, 2) }}</span></div>@endif
            @endforelse
            <div class="d-flex justify-content-between align-items-baseline border-top pt-3 mt-3 mb-3"><span class="fw-semibold">Total</span><span class="fs-4 fw-bold">₹{{ number_format((float) $booking->total_amount, 2) }}</span></div>
            @if ($payment)
                <div class="row g-3 border-top pt-1">
                    <x-detail class="col-6" label="Status"><x-status :value="$payment->payment_status" /></x-detail>
                    <x-detail class="col-6" label="Paid with" :value="\App\Services\Admin\Money::gatewayLabel($payment->gateway)" />
                    @if ($payment->paid_at)<x-detail class="col-12" label="Paid"><x-time :at="$payment->paid_at" /></x-detail>@endif
                    <x-detail class="col-12" label="Order number" :value="$payment->gateway_order_id" />
                    @if ($payment->gateway_payment_id)<x-detail class="col-12" label="Payment ID" :value="$payment->gateway_payment_id" />@endif
                </div>
            @else
                <p class="text-body-secondary mb-0">No payment attempt yet.</p>
            @endif
        </x-panel>

        <x-panel title="Change status" icon="sliders">
            <form action="{{ route('admin.bookings.status', $booking) }}" method="POST">
                @csrf
                <label for="status" class="form-label">New status</label>
                <select name="status" id="status" class="form-select @error('status') is-invalid @enderror" required>
                    <option value="">Now: {{ $statusLabel($booking->status) }}</option>
                    @foreach ($statuses as $st)<option value="{{ $st }}" @selected(old('status') === $st)>{{ $statusLabel($st) }}</option>@endforeach
                </select>
                @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <label for="reason" class="form-label mt-3">Reason</label>
                <input type="text" name="reason" id="reason" class="form-control @error('reason') is-invalid @enderror" maxlength="500" value="{{ old('reason') }}" placeholder="Customer asked to cancel by phone" required>
                @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">The devotee sees this in My Bookings, and in the email they get if you cancel.</div>
                <button type="submit" class="btn btn-primary w-100 mt-3">Save status</button>
                <div class="form-text">Cancelling a paid booking frees its slot. Send the refund from the payment gateway.</div>
                @if (in_array('cancelled', $statuses, true))
                    @include('admin.cancellations._rule', ['ruleMode' => $booking->service_mode])
                @endif
            </form>
        </x-panel>
    </div>
</div>
@endsection
