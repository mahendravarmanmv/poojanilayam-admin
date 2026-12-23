@extends('admin.layouts.app')
@section('title', 'Payments')

@section('content')
@php
    use App\Services\Admin\Money;
    use App\Support\Rupees;
    $filtered = request()->hasAny(['search', 'part', 'state', 'gateway', 'from', 'to']);
    $tiles = ['paid' => ['success', 'check2-circle'], 'pending' => ['warning', 'hourglass-split'], 'failed' => ['danger', 'x-circle'], 'refunded' => ['info', 'arrow-counterclockwise']];
@endphp
<x-page-head title="Payments" text="Every payment from bookings, orders and donations in one list.">
    <a href="{{ route('admin.payments.export', request()->only(['search', 'part', 'state', 'gateway', 'from', 'to'])) }}" class="btn btn-outline-primary"><i class="bi bi-download me-1"></i> Download Excel (CSV)</a>
</x-page-head>

<div class="row g-3 mb-3">
    @foreach ($tiles as $state => [$tone, $icon])
        <div class="col-6 col-xl-3">
            <a href="{{ route('admin.payments.index', ['state' => request('state') === $state ? null : $state] + request()->only(['search', 'part', 'gateway', 'from', 'to'])) }}" class="card pg-lift border-0 shadow-sm h-100 text-body text-decoration-none {{ request('state') === $state ? 'bg-' . $tone . '-subtle' : '' }}">
                <span class="card-body p-3 d-flex align-items-center gap-3">
                    <span class="pg-icon bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis d-none d-sm-inline-flex"><i class="bi bi-{{ $icon }}"></i></span>
                    <span><span class="d-block small text-body-secondary">{{ Money::STATES[$state] }}</span><span class="d-block fs-5 fw-bold lh-sm">{{ Rupees::full((float) ($totals[$state]->amount ?? 0)) }}</span><span class="d-block small text-body-secondary">{{ number_format((int) ($totals[$state]->total ?? 0)) }} {{ (int) ($totals[$state]->total ?? 0) === 1 ? 'payment' : 'payments' }}</span></span>
                </span>
            </a>
        </div>
    @endforeach
</div>

<div class="card border-0 shadow-sm">
    <form method="GET" action="{{ route('admin.payments.index') }}" class="card-body row g-2">
        <div class="col-12 col-xl-6"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Number, name, phone, email or payment ID" aria-label="Search payments"></div>
        <div class="col-6 col-md-4 col-xl-2"><select name="part" class="form-select" aria-label="Payment for" data-auto-submit><option value="">Everything</option>@foreach (Money::PARTS as $key => $part)<option value="{{ $key }}" @selected(request('part') === $key)>{{ $part['label'] }}</option>@endforeach</select></div>
        <div class="col-6 col-md-4 col-xl-2"><select name="state" class="form-select" aria-label="Status" data-auto-submit><option value="">Any status</option>@foreach (Money::STATES as $key => $label)<option value="{{ $key }}" @selected(request('state') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12 col-md-4 col-xl-2"><select name="gateway" class="form-select" aria-label="Paid with" data-auto-submit><option value="">Any method</option>@foreach (Money::GATEWAYS as $key => $label)<option value="{{ $key }}" @selected(request('gateway') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12 col-sm-6 col-md-4 col-xl-3"><div class="input-group"><span class="input-group-text">From</span><input type="date" name="from" class="form-control" value="{{ request('from') }}" aria-label="From date"></div></div>
        <div class="col-12 col-sm-6 col-md-4 col-xl-3"><div class="input-group"><span class="input-group-text">To</span><input type="date" name="to" class="form-control" value="{{ request('to') }}" aria-label="To date"></div></div>
        <div class="col-12 col-md-4 col-xl-auto d-flex gap-2"><button class="btn btn-primary flex-fill"><i class="bi bi-search"></i> Search</button>@if ($filtered)<a class="btn btn-light" href="{{ route('admin.payments.index') }}">Clear</a>@endif</div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Payment for</th><th>Customer</th><th class="text-end">Amount</th><th>Status</th><th>Paid with</th><th>Payment ID</th><th>Started</th></tr></thead>
            <tbody>
                @forelse ($payments as $row)
                    <tr>
                        <td><a href="{{ route(Money::PARTS[$row->part]['route'], $row->item_id) }}" class="d-flex align-items-center gap-2 fw-semibold text-body"><span class="pg-key pg-fill-{{ $row->part }}"></span><span class="text-nowrap">{{ $row->reference }}<span class="d-block small fw-normal text-body-secondary">{{ Money::PARTS[$row->part]['one'] }}</span></span></a></td>
                        <td><div>@if ($row->user_id)<a href="{{ route('admin.customers.show', $row->user_id) }}" class="text-body">{{ $row->customer ?: 'Customer' }}</a>@else{{ $row->customer ?: 'Guest' }}@endif<div class="small text-body-secondary">{{ $row->mobile ?: $row->email }}</div></div></td>
                        <td class="text-end fw-semibold">{{ Rupees::full((float) $row->amount, 2) }}</td>
                        <td><x-status :value="$row->state">{{ Money::STATES[$row->state] }}</x-status></td>
                        <td>{{ Money::gatewayLabel($row->gateway) }}</td>
                        <td class="small text-body-secondary text-break">{{ $row->gateway_payment ?: '-' }}</td>
                        <td class="small text-body-secondary"><x-time :at="$row->created_at" /></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="credit-card" title="No payments found">{{ $filtered ? 'Change the search or clear the filters.' : 'Payments appear here as soon as a customer starts one.' }}</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($payments->hasPages())<div class="card-footer">{{ $payments->links() }}</div>@endif
</div>
@endsection
