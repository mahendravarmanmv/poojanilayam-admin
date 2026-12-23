@extends('admin.layouts.app')
@section('title', 'Donations')

@section('content')
<x-page-head title="Donations" text="Donations made on the website, newest first.">
    <a href="{{ rtrim((string) config('store.frontend_url'), '/') }}/donations" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1"></i> See the page</a>
    <a href="{{ route('admin.donation-types.index') }}" class="btn btn-primary"><i class="bi bi-tags me-1"></i> Donation types</a>
</x-page-head>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><x-tile label="Amount received" :value="'₹' . number_format((float) $totals->paid_amount, 2)" icon="heart-fill" tone="success" /></div>
    <div class="col-6 col-xl-3"><x-tile label="Paid donations" :value="number_format((int) $totals->paid_count)" icon="check2-circle" tone="primary" /></div>
    <div class="col-6 col-xl-3"><x-tile label="Awaiting payment" :value="number_format((int) $totals->pending_count)" icon="hourglass-split" tone="warning" /></div>
    <div class="col-6 col-xl-3"><x-tile label="Failed or cancelled" :value="number_format((int) $totals->failed_count)" icon="x-circle" tone="danger" /></div>
</div>

<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.donations.index')" :fields="['q', 'status', 'type', 'from', 'to']">
        <div class="col-12 col-xl-6"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Donation ID, receipt, payment ID, donor, email or phone" aria-label="Search donations"></div>
        <div class="col-6 col-xl-3"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option>@foreach ($statuses as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
        <div class="col-6 col-xl-3"><select name="type" class="form-select" aria-label="Donation type" data-auto-submit><option value="">All types</option>@foreach ($donationTypes as $type)<option value="{{ $type->id }}" @selected((string) request('type') === (string) $type->id)>{{ $type->name }}</option>@endforeach</select></div>
        <div class="col-12 col-sm-6 col-xl-3"><div class="input-group"><span class="input-group-text">From</span><input type="date" name="from" value="{{ request('from') }}" class="form-control" aria-label="From date"></div></div>
        <div class="col-12 col-sm-6 col-xl-3"><div class="input-group"><span class="input-group-text">To</span><input type="date" name="to" value="{{ request('to') }}" class="form-control" aria-label="To date"></div></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Donation</th><th>Donor</th><th>For</th><th class="text-end">Amount</th><th>Status</th><th>Payment</th><th>Receipt</th><th>Given</th><th class="text-end">Details</th></tr></thead>
            <tbody>
                @forelse ($donations as $donation)
                    @php $payment = $donation->payments->first(); @endphp
                    <tr>
                        <td><a href="{{ route('admin.donations.show', $donation) }}" class="fw-semibold text-body">{{ $donation->donation_id }}</a></td>
                        <td><div>{{ $donation->donor_name }}@if ($donation->is_anonymous) <x-status tone="secondary" icon="lock-fill">Private</x-status>@endif<div class="small text-body-secondary text-break">{{ $donation->donor_mobile ?: ($donation->donor_email ?: 'No phone or email') }}</div></div></td>
                        <td><div>{{ $donation->donationType?->name ?? '-' }}@if ($donation->donationCampaign || $donation->temple)<div class="small text-body-secondary">{{ $donation->donationCampaign?->name ?? $donation->temple?->name }}</div>@endif</div></td>
                        <td class="text-end fw-semibold text-nowrap">₹{{ number_format((float) $donation->amount, 2) }}</td>
                        <td><x-status :value="$donation->status" :tone="$donation->status === 'refunded' ? 'info' : null" /></td>
                        <td>@if ($payment)<div>{{ \App\Services\Admin\Money::gatewayLabel($payment->gateway) }} · {{ ucfirst($payment->payment_status) }}<div class="small text-body-secondary text-break">{{ $payment->gateway_payment_id ?: $payment->gateway_order_id }}</div></div>@else<span class="text-body-secondary">-</span>@endif</td>
                        <td>@if ($donation->receipt)<span class="small text-break">{{ $donation->receipt->receipt_number }}</span>@else<span class="text-body-secondary">Not issued</span>@endif</td>
                        <td class="small text-body-secondary"><x-time :at="$donation->created_at" /></td>
                        <td class="text-end"><a href="{{ route('admin.donations.show', $donation) }}" class="btn btn-sm btn-outline-primary" aria-label="Open donation {{ $donation->donation_id }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><x-empty icon="heart" title="No donations found">{{ request()->hasAny(['q', 'status', 'type', 'from', 'to']) ? 'Try clearing the filters.' : 'Donations made on the website appear here.' }}</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($donations->hasPages())<div class="card-footer">{{ $donations->links() }}</div>@endif
</div>
@endsection
