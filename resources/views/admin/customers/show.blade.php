@extends('admin.layouts.app')
@section('title', $customer->name ?: 'Customer')

@section('content')
@php
    use App\Services\Admin\Money;
    use App\Support\Rupees;
@endphp
<x-page-head :title="$customer->name ?: 'Customer'" :text="'Customer number ' . $profile->customer_number" :back="route('admin.customers.index')" back-text="All customers">
    @if ($customer->mobile)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $customer->mobile) }}" class="btn btn-outline-primary"><i class="bi bi-telephone me-1"></i> Call</a>@endif
    @if ($customer->email)<a href="mailto:{{ $customer->email }}" class="btn btn-outline-primary"><i class="bi bi-envelope me-1"></i> Email</a>@endif
</x-page-head>

<div class="row g-3">
    <div class="col-12 col-xl-8 order-2 order-xl-1">
        <x-panel title="Bookings, orders and donations" flush>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Reference</th><th class="text-end">Amount</th><th>Payment</th><th class="d-xl-none d-xxl-table-cell">Paid with</th><th>When</th></tr></thead>
                    <tbody>
                        @forelse ($payments as $row)
                            <tr>
                                <td><a href="{{ route(Money::PARTS[$row->part]['route'], $row->item_id) }}" class="d-flex align-items-center gap-2 fw-semibold text-body"><span class="pg-key pg-fill-{{ $row->part }}"></span><span class="text-nowrap">{{ $row->reference }}<span class="d-block small fw-normal text-body-secondary">{{ Money::PARTS[$row->part]['one'] }}</span></span></a></td>
                                <td class="text-end fw-semibold">{{ Rupees::full((float) $row->amount, 2) }}</td>
                                <td><x-status :value="$row->state">{{ Money::STATES[$row->state] }}</x-status></td>
                                <td class="d-xl-none d-xxl-table-cell">{{ Money::gatewayLabel($row->gateway) }}</td>
                                <td class="small text-body-secondary"><x-time :at="$row->created_at" format="d M Y" class="d-block text-nowrap" /><x-time :at="$row->created_at" format="h:i A" class="d-block text-nowrap" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty icon="bag" title="Nothing yet">This customer has not booked, bought or donated.</x-empty></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-panel>
    </div>
    <div class="col-12 col-xl-4 order-1 order-xl-2 d-flex flex-column gap-3">
        <section class="pg-peacock text-white rounded-4 p-4">
            <div class="text-white-50">Paid in total</div>
            <div class="fs-1 fw-bold lh-sm">{{ Rupees::full($spent) }}</div>
            <div class="small text-white-50">{{ $payments->where('state', 'paid')->count() }} paid, {{ $family }} family {{ $family === 1 ? 'member' : 'members' }} saved</div>
        </section>
        <x-panel title="Account">
            <div class="row g-3">
                <x-detail class="col-12" label="Email">{{ $customer->email ?: '-' }} @if ($customer->email_verified_at)<i class="bi bi-patch-check-fill text-success" title="Confirmed"></i><span class="visually-hidden">confirmed</span>@endif</x-detail>
                <x-detail class="col-6" label="Phone" :value="$customer->mobile" />
                <x-detail class="col-6" label="Status"><x-status :value="$customer->status" /></x-detail>
                <x-detail class="col-6" label="Joined"><x-time :at="$customer->created_at" format="d M Y" /></x-detail>
                <x-detail class="col-6" label="Signs in with" :value="$google ? 'Google' : 'Email and password'" />
            </div>
        </x-panel>
        <x-panel title="Saved addresses">
            @forelse ($addresses as $address)
                <address class="mb-0 {{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                    <span class="fw-semibold d-block">{{ $address->name ?: ucfirst((string) $address->address_type) }}@if ($address->is_default) <x-status tone="info">Default</x-status>@endif</span>
                    <span class="small text-body-secondary">{{ collect([$address->address_line_1, $address->address_line_2, $address->landmark, $address->city?->name, $address->state?->name, $address->postal_code])->filter()->implode(', ') }}@if ($address->phone)<br>{{ $address->phone }}@endif</span>
                </address>
            @empty
                <p class="text-body-secondary mb-0">No address saved.</p>
            @endforelse
        </x-panel>
        @if ($tickets->isNotEmpty())
            <x-panel title="Support tickets">
                @foreach ($tickets as $ticket)
                    <a href="{{ route('admin.support.show', $ticket->id) }}" class="d-flex justify-content-between align-items-center gap-3 text-body rounded-3 p-2 mx-n2 pg-row text-decoration-none"><span class="overflow-hidden"><span class="d-block fw-semibold text-truncate">{{ $ticket->subject }}</span><span class="small text-body-secondary">{{ $ticket->ticket_id }}</span></span><x-status :value="$ticket->status" /></a>
                @endforeach
            </x-panel>
        @endif
    </div>
</div>
@endsection
