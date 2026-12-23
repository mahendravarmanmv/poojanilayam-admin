@extends('admin.layouts.app')
@section('title', 'Donation ' . $donation->donation_id)

@section('content')
<x-page-head :title="$donation->donation_id" :text="($donation->donationType?->name ?? 'Donation') . ' by ' . $donation->donor_name" :back="route('admin.donations.index')" back-text="Back to donations">
    <x-slot:badge><x-status :value="$donation->status" :tone="$donation->status === 'refunded' ? 'info' : null" /></x-slot:badge>
</x-page-head>

<div class="row g-3">
    <div class="col-12 col-xl-8 d-flex flex-column gap-3">
        <x-panel title="Donation" icon="heart">
            <div class="fs-1 fw-bold lh-1 mb-4">₹{{ number_format((float) $donation->amount, 2) }}</div>
            <div class="row g-3">
                <x-detail label="For" :value="$donation->donationType?->name" />
                @if ($donation->donationCampaign)<x-detail label="Campaign" :value="$donation->donationCampaign->name" />@endif
                @if ($donation->temple)<x-detail label="Temple" :value="$donation->temple->name" />@endif
                <x-detail label="Purpose" :value="$donation->purpose" />
                <x-detail label="Given"><x-time :at="$donation->created_at" /></x-detail>
                <x-detail label="Paid"><x-time :at="$donation->paid_at" none="Not paid" /></x-detail>
                <x-detail label="Payment reference" :value="$donation->payment_reference" />
                <x-detail label="Order reference" :value="$donation->reference_id" />
                @if ($donation->donor_message)<x-detail class="col-12" label="Message from the donor" :value="$donation->donor_message" />@endif
            </div>
        </x-panel>

        <x-panel title="Payment Attempts" icon="credit-card" flush>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Payment ID</th><th>Paid with</th><th class="text-end">Amount</th><th>Status</th><th>Paid</th></tr></thead>
                    <tbody>
                        @forelse ($donation->payments as $payment)
                            <tr>
                                <td><div class="text-break"><span class="fw-semibold">{{ $payment->gateway_payment_id ?: 'Not paid' }}</span><div class="small text-body-secondary">{{ $payment->gateway_order_id }}</div></div></td>
                                <td>{{ \App\Services\Admin\Money::gatewayLabel($payment->gateway) }}{{ $payment->paymentMethod() ? ', ' . strtoupper(str_replace('_', ' ', $payment->paymentMethod())) : '' }}</td>
                                <td class="text-end fw-semibold">₹{{ number_format((float) $payment->amount, 2) }}</td>
                                <td><x-status :value="$payment->payment_status" /></td>
                                <td class="small text-body-secondary"><x-time :at="$payment->paid_at" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-body-secondary py-4">No payment attempts recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-panel>

        <x-panel title="History" icon="clock-history">
            <ul class="list-unstyled pg-timeline mb-0">
                @forelse ($donation->statusHistories->sortByDesc('changed_at') as $history)
                    <li><div class="fw-semibold">{{ ucfirst($history->to_status) }}</div>@if ($history->remarks)<div>{{ $history->remarks }}</div>@endif<div class="small text-body-secondary"><x-time :at="$history->changed_at" />{{ $history->changedBy ? ', by ' . $history->changedBy->name : '' }}</div></li>
                @empty
                    <li class="text-body-secondary">No status history recorded.</li>
                @endforelse
            </ul>
        </x-panel>
    </div>

    <div class="col-12 col-xl-4 d-flex flex-column gap-3">
        <x-panel title="Donor" icon="person">
            @if ($donation->is_anonymous)<div class="alert alert-secondary small"><i class="bi bi-lock-fill me-1"></i> Private: the donor asked to keep their name out of public thanks.</div>@endif
            <div class="row g-3">
                <x-detail class="col-12" label="Name" :value="$donation->donor_name" />
                <x-detail class="col-12 col-sm-6 col-xl-12" label="Phone" :value="$donation->donor_mobile" />
                <x-detail class="col-12 col-sm-6 col-xl-12" label="Email" :value="$donation->donor_email" />
                <x-detail class="col-12 col-sm-6 col-xl-12" label="PAN" :value="$donation->pan" />
                <x-detail class="col-12 col-sm-6 col-xl-12" label="Address" :value="$donation->address" />
            </div>
        </x-panel>
        <x-panel title="Receipt" icon="file-earmark-text">
            @if ($donation->receipt)
                <div class="row g-3">
                    <x-detail class="col-12" label="Receipt number" :value="$donation->receipt->receipt_number" />
                    <x-detail class="col-6" label="Status"><x-status :value="$donation->receipt->status" /></x-detail>
                    <x-detail class="col-6" label="Issued"><x-time :at="$donation->receipt->issued_at" /></x-detail>
                </div>
                @if ($donation->receipt->file_url)
                    <a class="btn btn-outline-primary w-100 mt-3" href="{{ $donation->receipt->file_url }}" target="_blank" rel="noopener">Open receipt</a>
                @elseif ($donation->receipt->file_path)
                    <p class="small text-body-secondary mt-3 mb-0">Receipt file: {{ $donation->receipt->file_path }}</p>
                @endif
            @else
                <p class="text-body-secondary mb-0">No receipt has been issued for this donation.</p>
            @endif
        </x-panel>
    </div>
</div>
@endsection
