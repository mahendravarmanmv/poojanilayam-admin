@extends('admin.layouts.app')
@section('title', 'Priest booking ' . ($priestBooking->booking_number ?? '#' . $priestBooking->id))

@section('content')
@php
    $time = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->format('h:i A') : null;
    $phone = preg_replace('/[^0-9+]/', '', (string) $priestBooking->mobile);
@endphp
<x-page-head :title="$priestBooking->booking_number ?? '#' . $priestBooking->id" :text="'Booked ' . $priestBooking->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A')" :back="route('admin.priest-bookings.index')" back-text="Back to priest bookings">
    <x-slot:badge><x-status :value="$priestBooking->booking_status" :tone="$priestBooking->paymentExpired() ? 'secondary' : null">{{ $priestBooking->statusLabel() }}</x-status></x-slot:badge>
    @if ($phone)<a href="tel:{{ $phone }}" class="btn btn-outline-primary"><i class="bi bi-telephone me-1"></i> Call customer</a>@endif
</x-page-head>

@if ($priestBooking->booking_status === 'payment_review')
    <div class="alert alert-info d-flex gap-3"><i class="bi bi-exclamation-circle fs-4 lh-1"></i><div>This booking was paid, but the slot clashed with another booking for the same priest. Confirm it after arranging the time with the customer, or cancel it and refund the payment from the PayU dashboard (Cashfree for payments made before the switch).</div></div>
@endif

<div class="row g-3">
    <div class="col-12 col-lg-8 d-flex flex-column gap-3">
        @include('admin.cancellations._panel', ['cancellationType' => 'priest', 'cancellationBookingId' => $priestBooking->id])

        <x-panel title="Booking" icon="calendar-check">
            <div class="row g-3 g-md-4">
                <x-detail class="col-12 col-sm-6" label="Service" :value="$priestBooking->service_name ?? 'Priest service'" />
                <x-detail class="col-12 col-sm-6" label="Priest">@if ($priestBooking->pujariProfile)<a href="{{ route('admin.verifications.pujaris.show', $priestBooking->pujariProfile) }}">{{ $priestBooking->pujariProfile->display_name }}</a>@include('admin.bookings._priest-contact', ['contact' => $priestBooking->pujariProfile->user])@else Priest removed @endif</x-detail>
                <x-detail class="col-12 col-sm-6" label="Date and time">{{ $priestBooking->booking_date ? \Illuminate\Support\Carbon::parse($priestBooking->booking_date)->format('D, d M Y') : 'Not set' }}@if ($priestBooking->start_time)<span class="d-block">{{ $time($priestBooking->start_time) }}{{ $priestBooking->end_time ? ' to ' . $time($priestBooking->end_time) : '' }}</span>@endif</x-detail>
                <x-detail class="col-12 col-sm-6" label="Duration" :value="($priestBooking->duration_minutes ?? 0) . ' minutes'" />
                <x-detail class="col-12" label="Customer address" :value="collect([$priestBooking->address, $priestBooking->city, $priestBooking->state])->filter()->map(fn ($part) => trim($part))->implode(', ') . ($priestBooking->pincode ? ' - ' . $priestBooking->pincode : '')" />
                @if ($priestBooking->sankalpam)
                    <x-detail class="col-12" label="Sankalpam (names, gotram, nakshatram)" :value="$priestBooking->sankalpam" />
                @endif
            </div>
        </x-panel>

        <x-panel title="Customer" icon="person">
            <div class="row g-3">
                <x-detail class="col-12 col-sm-6 col-xl-4" label="Name" :value="trim($priestBooking->first_name . ' ' . $priestBooking->last_name)" />
                <x-detail class="col-12 col-sm-6 col-xl-4" label="Phone" :value="$priestBooking->mobile" />
                <x-detail class="col-12 col-xl-4" label="Email" :value="$priestBooking->email" />
            </div>
        </x-panel>

        <x-panel title="Payments" icon="credit-card" flush>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Payment ID</th><th>Paid with</th><th class="text-end">Amount</th><th>Status</th><th>Paid</th></tr></thead>
                    <tbody>
                        @forelse ($priestBooking->payments as $payment)
                            <tr>
                                <td class="text-break fw-semibold">{{ $payment->gateway_payment_id ?? $payment->gateway_order_id ?? '-' }}</td>
                                <td>{{ \App\Services\Admin\Money::gatewayLabel($payment->gateway) }}</td>
                                <td class="text-end fw-semibold">₹{{ number_format((float) $payment->amount, 2) }}</td>
                                <td><x-status :value="$payment->payment_status ?: 'pending'" /></td>
                                <td class="small text-body-secondary"><x-time :at="$payment->paid_at" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-body-secondary py-4">No payment attempt yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-panel>
    </div>

    <div class="col-12 col-lg-4 d-flex flex-column gap-3">
        @if ($nextStatuses)
            <x-panel title="Change status" icon="sliders">
                <div class="d-grid gap-2">
                    @foreach ($nextStatuses as $status)
                        <form method="POST" action="{{ route('admin.priest-bookings.status', $priestBooking) }}" data-confirm="Mark this booking as {{ strtolower($bookingStatuses[$status]) }}?" data-confirm-tone="{{ $status === 'cancelled' ? 'danger' : 'primary' }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="booking_status" value="{{ $status }}">
                            <button type="submit" class="btn w-100 {{ $status === 'cancelled' ? 'btn-outline-danger' : 'btn-primary' }}">Mark as {{ strtolower($bookingStatuses[$status]) }}</button>
                        </form>
                    @endforeach
                    @error('booking_status')<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
                @if (in_array('cancelled', $nextStatuses, true))
                    @include('admin.cancellations._rule', ['ruleMode' => $priestBooking->service_mode])
                @endif
            </x-panel>
        @endif

        @include('admin.bookings._meeting', ['meetingBooking' => $priestBooking, 'meetingAction' => route('admin.priest-bookings.meeting', $priestBooking)])

        <x-panel title="Amount" icon="receipt">
            <div class="d-flex justify-content-between gap-3 mb-2"><span>{{ $priestBooking->service_name ?? 'Service' }}</span><span class="text-nowrap">₹{{ number_format((float) $priestBooking->service_amount, 2) }}</span></div>
            @if (is_array($priestBooking->tax_details) && $priestBooking->tax_details)
                @foreach ($priestBooking->tax_details as $tax)
                    <div class="d-flex justify-content-between gap-3 mb-2 text-body-secondary"><span>{{ $tax['name'] ?? 'Tax' }} ({{ (float) ($tax['percentage'] ?? 0) }}%)</span><span class="text-nowrap">₹{{ number_format((float) ($tax['amount'] ?? 0), 2) }}</span></div>
                @endforeach
            @else
                <div class="d-flex justify-content-between gap-3 mb-2 text-body-secondary"><span>Tax</span><span class="text-nowrap">₹{{ number_format((float) $priestBooking->tax_amount, 2) }}</span></div>
            @endif
            <div class="d-flex justify-content-between align-items-baseline border-top pt-3 mt-3"><span class="fw-semibold">Total</span><span class="fs-4 fw-bold">₹{{ number_format((float) $priestBooking->total_amount, 2) }}</span></div>
            <div class="d-flex justify-content-between align-items-center mt-2"><span class="text-body-secondary">Payment</span><x-status :value="$priestBooking->payment_status ?: 'pending'" /></div>
        </x-panel>

        <x-panel title="Dates" icon="clock-history">
            <div class="row g-3">
                <x-detail class="col-12" label="Booked"><x-time :at="$priestBooking->created_at" /></x-detail>
                <x-detail class="col-12" label="Last change"><x-time :at="$priestBooking->updated_at" /></x-detail>
                @if ($priestBooking->payment_expires_at)<x-detail class="col-12" label="Pay before"><x-time :at="$priestBooking->payment_expires_at" /></x-detail>@endif
            </div>
        </x-panel>
    </div>
</div>
@endsection
