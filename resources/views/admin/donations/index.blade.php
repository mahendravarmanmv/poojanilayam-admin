@extends('admin.layouts.app')

@section('content')
@php $frontendUrl = rtrim((string) config('store.frontend_url'), '/'); @endphp
<div class="container-fluid py-3">

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Donations Directory</h1>
            <p class="text-muted mb-0">Donations made on the website, with their online payment status.</p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ $frontendUrl }}/donations" target="_blank" rel="noopener" class="btn btn-outline-primary">
                <i class="bi bi-box-arrow-up-right me-1"></i> View Donations Page
            </a>
            <a href="{{ route('admin.donation-types.index') }}" class="btn btn-primary">
                <i class="bi bi-tags me-1"></i> Donation Types
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                <div class="text-muted small">Amount received</div>
                <div class="h4 mb-0 text-success">₹{{ number_format((float) $totals->paid_amount, 2) }}</div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                <div class="text-muted small">Successful donations</div>
                <div class="h4 mb-0">{{ (int) $totals->paid_count }}</div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                <div class="text-muted small">Awaiting payment</div>
                <div class="h4 mb-0 text-warning">{{ (int) $totals->pending_count }}</div>
            </div></div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100"><div class="card-body">
                <div class="text-muted small">Failed / cancelled</div>
                <div class="h4 mb-0 text-danger">{{ (int) $totals->failed_count }}</div>
            </div></div>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.donations.index') }}" class="card card-body border-0 shadow-sm rounded-4 mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-xl-2">
                <label class="form-label small text-muted mb-1" for="q">Search</label>
                <input type="search" id="q" name="q" value="{{ request('q') }}" class="form-control"
                    placeholder="Donation ID, reference, receipt, payment ID, donor, email, phone">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-muted mb-1" for="status">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-muted mb-1" for="type">Donation type</label>
                <select id="type" name="type" class="form-select">
                    <option value="">All types</option>
                    @foreach ($donationTypes as $type)
                        <option value="{{ $type->id }}" @selected((string) request('type') === (string) $type->id)>{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-muted mb-1" for="from">From</label>
                <input type="date" id="from" name="from" value="{{ request('from') }}" class="form-control">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-muted mb-1" for="to">To</label>
                <input type="date" id="to" name="to" value="{{ request('to') }}" class="form-control">
            </div>
            <div class="col-6 col-md-3 col-xl-1"><button class="btn btn-primary w-100">Filter</button></div>
            <div class="col-6 col-md-3 col-xl-1"><a href="{{ route('admin.donations.index') }}" class="btn btn-outline-secondary w-100">Clear</a></div>
        </div>
        @if ($errors->any())
            <div class="text-danger small mt-2">{{ $errors->first() }}</div>
        @endif
    </form>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr>
                    <th>Donation ID</th><th>Donor</th><th>Type / Campaign</th>
                    <th class="text-end">Amount</th><th>Status</th><th>Payment</th><th>Receipt</th><th>Created Date</th><th class="text-end">Action</th>
                </tr></thead>
                <tbody>
                @forelse ($donations as $donation)
                    @php
                        $statusClass = match ($donation->status) {
                            'successful' => 'success',
                            'failed', 'cancelled', 'refunded' => 'danger',
                            'processing' => 'info',
                            default => 'warning',
                        };
                        $payment = $donation->payments->first();
                        $paymentClass = match ($payment?->payment_status) {
                            'success' => 'success',
                            'failed' => 'danger',
                            default => 'warning',
                        };
                    @endphp
                    <tr>
                        <td><div class="fw-semibold">{{ $donation->donation_id }}</div><small class="text-muted">{{ $donation->reference_id }}</small></td>
                        <td>
                            <div class="fw-semibold">{{ $donation->donor_name }}</div>
                            <small class="text-muted d-block">{{ $donation->donor_email ?: 'No email' }}</small>
                            <small class="text-muted">{{ $donation->donor_mobile ?: 'No phone' }}</small>
                            @if ($donation->is_anonymous)
                                <span class="badge text-bg-light border ms-1">Private</span>
                            @endif
                        </td>
                        <td><div>{{ $donation->donationType?->name ?? '—' }}</div><small class="text-muted">{{ $donation->donationCampaign?->name ?? ($donation->temple?->name ?? 'General donation') }}</small></td>
                        <td class="text-end text-nowrap fw-semibold">{{ $donation->currency_code }} {{ number_format((float) $donation->amount, 2) }}</td>
                        <td><span class="badge text-bg-{{ $statusClass }}">{{ ucfirst($donation->status) }}</span></td>
                        <td>
                            @if ($payment)
                                <span class="badge text-bg-{{ $paymentClass }}">{{ ucfirst($payment->gateway) }} · {{ ucfirst($payment->payment_status) }}</span>
                                <small class="d-block text-muted">{{ $payment->gateway_payment_id ?: $payment->gateway_order_id }}</small>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($donation->receipt)
                                <span class="badge text-bg-{{ $donation->receipt->status === 'issued' ? 'success' : 'secondary' }}">{{ ucfirst($donation->receipt->status) }}</span>
                                <small class="d-block text-muted">{{ $donation->receipt->receipt_number }}</small>
                            @else <span class="text-muted">Not issued</span> @endif
                        </td>
                        <td class="text-nowrap">{{ $donation->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                        <td class="text-end"><a href="{{ route('admin.donations.show', $donation) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center py-5">
                        <div class="fw-semibold mb-1">No donations found.</div>
                        <div class="text-muted small">
                            @if (request()->hasAny(['q', 'status', 'type', 'from', 'to']) && request()->query())
                                Try clearing the filters.
                            @else
                                Donations made on the website's Donations page will appear here.
                            @endif
                        </div>
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($donations->hasPages())<div class="card-footer bg-body">{{ $donations->links() }}</div>@endif
    </div>
</div>
@endsection
