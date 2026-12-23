@extends('admin.layouts.app')
@section('title', 'Consultation ' . $booking->booking_id)

@section('content')
@php $customer = $booking->customerProfile?->user; @endphp
<x-page-head :title="$booking->booking_id" :text="$booking->service?->name ?? 'Consultation'" :back="route('admin.astrology.index')" back-text="All consultations">
    <x-slot:badge><x-status :value="$booking->status">{{ $statuses[$booking->status] ?? ucfirst($booking->status) }}</x-status></x-slot:badge>
</x-page-head>

<div class="row g-3">
    <div class="col-12 col-lg-8 d-flex flex-column gap-3">
        @include('admin.cancellations._panel', ['cancellationType' => 'astrology', 'cancellationBookingId' => $booking->id])
        <x-panel title="Session">
            <div class="row g-3">
                <x-detail label="Astrologer" :value="$booking->astrologer?->display_name" />
                <x-detail label="Date" :value="$booking->booking_date?->format('d M Y')" />
                <x-detail label="Time" :value="$booking->start_time ? \Illuminate\Support\Carbon::parse($booking->start_time)->format('h:i A') : null" />
                <x-detail label="How" :value="\Illuminate\Support\Str::headline((string) $booking->consultation_mode)" />
                <x-detail label="Amount" :value="'₹' . number_format((float) $booking->total_amount, 2)" />
                <x-detail label="Paid"><x-time :at="$booking->payment_confirmed_at" none="Not paid" /></x-detail>
                @if ($booking->customer_notes || $booking->consultation?->customer_question)<x-detail class="col-12" label="Customer's question" :value="$booking->customer_notes ?: $booking->consultation->customer_question" />@endif
                @if ($booking->consultation?->astrologer_notes)<x-detail class="col-12" label="Astrologer's notes" :value="$booking->consultation->astrologer_notes" />@endif
            </div>
        </x-panel>
        <x-panel title="Customer">
            <div class="row g-3">
                <x-detail label="Name">@if ($customer)<a href="{{ route('admin.customers.show', $customer->id) }}">{{ $customer->name }}</a>@else-@endif</x-detail>
                <x-detail label="Phone" :value="$customer?->mobile" />
                <x-detail class="col-12 col-md-4" label="Email" :value="$customer?->email" />
            </div>
        </x-panel>
    </div>
    <div class="col-12 col-lg-4 d-flex flex-column gap-3">
        <x-panel title="Change status">
            <form action="{{ route('admin.astrology.status', $booking) }}" method="POST">
                @csrf
                <label class="form-label" for="status">New status</label>
                <select name="status" id="status" class="form-select mb-3" required>@foreach (['confirmed', 'accepted', 'in_progress', 'completed', 'cancelled'] as $key)<option value="{{ $key }}" @selected(old('status', $booking->status) === $key)>{{ $statuses[$key] }}</option>@endforeach</select>
                <label class="form-label" for="reason">Reason</label>
                <input type="text" name="reason" id="reason" class="form-control mb-3" value="{{ old('reason') }}" maxlength="500" required>
                <button type="submit" class="btn btn-primary w-100">Save status</button>
            </form>
        </x-panel>
        @if ($booking->statusHistories->isNotEmpty())
            <x-panel title="History">
                <ul class="list-unstyled pg-timeline mb-0">
                    @foreach ($booking->statusHistories as $step)
                        <li><div class="fw-semibold">{{ $statuses[$step->to_status] ?? ucfirst($step->to_status) }}</div>@if ($step->remarks)<div>{{ $step->remarks }}</div>@endif<div class="small text-body-secondary"><x-time :at="$step->changed_at" />{{ $step->changedBy ? ', ' . $step->changedBy->name : '' }}</div></li>
                    @endforeach
                </ul>
            </x-panel>
        @endif
    </div>
</div>
@endsection
