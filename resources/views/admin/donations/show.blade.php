@extends('admin.layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <a href="{{ route('admin.donations.index') }}" class="text-decoration-none small">&larr; Back to donations</a>
            <h1 class="h3 fw-bold mt-2 mb-1">Donation Details</h1>
            <p class="text-muted mb-0">{{ $donation->donation_id }}</p>
        </div>
        @php
            $statusClass = match ($donation->status) {
                'successful' => 'success',
                'failed', 'cancelled', 'refunded' => 'danger',
                'processing' => 'info',
                default => 'warning',
            };
        @endphp
        <span class="badge text-bg-{{ $statusClass }} fs-6">{{ ucfirst($donation->status) }}</span>
    </div>

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header bg-body fw-semibold">Donation Information</div>
                <div class="card-body"><dl class="row mb-0">
                    <dt class="col-sm-4 text-muted">Donation ID</dt><dd class="col-sm-8">{{ $donation->donation_id }}</dd>
                    <dt class="col-sm-4 text-muted">Reference ID</dt><dd class="col-sm-8">{{ $donation->reference_id }}</dd>
                    <dt class="col-sm-4 text-muted">Amount</dt><dd class="col-sm-8 fw-semibold">{{ $donation->currency_code }} {{ number_format((float) $donation->amount, 2) }}</dd>
                    <dt class="col-sm-4 text-muted">Donation Type</dt><dd class="col-sm-8">{{ $donation->donationType?->name ?? '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Campaign</dt><dd class="col-sm-8">{{ $donation->donationCampaign?->name ?? '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Temple</dt><dd class="col-sm-8">{{ $donation->temple?->name ?? '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Purpose</dt><dd class="col-sm-8">{{ $donation->purpose ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Donor Message</dt><dd class="col-sm-8">{{ $donation->donor_message ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Payment Reference</dt><dd class="col-sm-8">{{ $donation->payment_reference ?: '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Paid At</dt><dd class="col-sm-8">{{ $donation->paid_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</dd>
                    <dt class="col-sm-4 text-muted">Created At</dt><dd class="col-sm-8">{{ $donation->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</dd>
                </dl></div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header bg-body fw-semibold">Payment Attempts</div>
                <div class="table-responsive"><table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>Gateway</th><th>Order ID</th><th>Payment ID</th><th>Method</th><th class="text-end">Amount</th><th>Status</th><th>Paid At</th></tr></thead>
                    <tbody>
                    @forelse ($donation->payments as $payment)
                        @php $paymentClass = match ($payment->payment_status) { 'success' => 'success', 'failed' => 'danger', default => 'warning' }; @endphp
                        <tr>
                            <td>{{ ucfirst($payment->gateway) }}</td>
                            <td><code class="small">{{ $payment->gateway_order_id }}</code></td>
                            <td>{{ $payment->gateway_payment_id ?: '—' }}</td>
                            <td>{{ $payment->paymentMethod() ? strtoupper(str_replace('_', ' ', $payment->paymentMethod())) : '—' }}</td>
                            <td class="text-end text-nowrap">{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}</td>
                            <td><span class="badge text-bg-{{ $paymentClass }}">{{ ucfirst($payment->payment_status) }}</span></td>
                            <td class="text-nowrap">{{ $payment->paid_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                        </tr>
                    @empty <tr><td colspan="7" class="text-center text-muted py-4">No payment attempts recorded.</td></tr> @endforelse
                    </tbody>
                </table></div>
            </div>

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-body fw-semibold">Status History</div>
                <div class="table-responsive"><table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th>From</th><th>To</th><th>Source</th><th>Changed By</th><th>Changed At</th><th>Remarks</th></tr></thead>
                    <tbody>
                    @forelse ($donation->statusHistories->sortByDesc('changed_at') as $history)
                        <tr>
                            <td>{{ $history->from_status ? ucfirst($history->from_status) : '—' }}</td>
                            <td>{{ ucfirst($history->to_status) }}</td><td>{{ $history->source ?: '—' }}</td>
                            <td>{{ $history->changedBy?->name ?? 'System' }}</td>
                            <td class="text-nowrap">{{ $history->changed_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</td>
                            <td>{{ $history->remarks ?: '—' }}</td>
                        </tr>
                    @empty <tr><td colspan="6" class="text-center text-muted py-4">No status history recorded.</td></tr> @endforelse
                    </tbody>
                </table></div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header bg-body fw-semibold">Donor Details</div>
                <div class="card-body">
                    <h2 class="h5 mb-2">{{ $donation->donor_name }}</h2>
                    @if ($donation->is_anonymous)
                        <p class="small mb-2"><span class="badge text-bg-light border">Private</span> Donor asked to keep their name out of public acknowledgements.</p>
                    @endif
                    <dl class="row mb-0 small">
                        <dt class="col-4 text-muted">Email</dt><dd class="col-8">{{ $donation->donor_email ?: '—' }}</dd>
                        <dt class="col-4 text-muted">Mobile</dt><dd class="col-8">{{ $donation->donor_mobile ?: '—' }}</dd>
                        <dt class="col-4 text-muted">PAN</dt><dd class="col-8">{{ $donation->pan ?: '—' }}</dd>
                        <dt class="col-4 text-muted">Address</dt><dd class="col-8 mb-0">{{ $donation->address ?: '—' }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-body fw-semibold">Receipt</div>
                <div class="card-body">
                    @if ($donation->receipt)
                        <dl class="row mb-0">
                            <dt class="col-5 text-muted">Receipt No.</dt><dd class="col-7">{{ $donation->receipt->receipt_number }}</dd>
                            <dt class="col-5 text-muted">Status</dt><dd class="col-7">{{ ucfirst($donation->receipt->status) }}</dd>
                            <dt class="col-5 text-muted">Issued At</dt><dd class="col-7">{{ $donation->receipt->issued_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</dd>
                        </dl>
                        @if ($donation->receipt->file_url)
                            <a class="btn btn-outline-primary w-100 mt-3" href="{{ $donation->receipt->file_url }}" target="_blank" rel="noopener">Open Receipt</a>
                        @elseif ($donation->receipt->file_path)
                            <p class="small text-muted mt-3 mb-0">Receipt file path: {{ $donation->receipt->file_path }}</p>
                        @endif
                    @else
                        <p class="text-muted mb-0">No receipt has been issued for this donation.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
