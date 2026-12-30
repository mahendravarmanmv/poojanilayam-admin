@extends('admin.layouts.app')
@section('title', 'Customers')

@section('content')
<x-page-head title="Customers" text="People with an account on the website." />

<div class="card border-0 shadow-sm">
    <form method="GET" action="{{ route('admin.customers.index') }}" class="card-body row g-2">
        <div class="col-12 col-md"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Name, phone, email or customer number" aria-label="Search customers"></div>
        <div class="col-12 col-md-4 col-xl-3"><select name="show" class="form-select" aria-label="Which customers" data-auto-submit>@foreach (['' => 'All customers', 'active' => 'Booked, bought or donated', 'none' => 'Nothing booked yet', 'new' => 'Joined in the last 30 days'] as $key => $label)<option value="{{ $key }}" @selected((string) request('show') === $key)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-12 col-md-auto d-flex gap-2"><button class="btn btn-primary flex-fill"><i class="bi bi-search"></i> Search</button>@if (request()->hasAny(['search', 'show']))<a class="btn btn-light" href="{{ route('admin.customers.index') }}">Clear</a>@endif</div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Customer</th><th>Phone</th><th>Booked and bought</th><th>Joined</th><th class="text-end">Details</th></tr></thead>
            <tbody>
                @forelse ($customers as $customer)
                    <tr>
                        <td>
                            <a href="{{ route('admin.customers.show', $customer->id) }}" class="d-flex align-items-center gap-3 text-body">
                                <span class="pg-icon rounded-circle bg-primary-subtle text-primary-emphasis fs-6 fw-bold">{{ mb_strtoupper(mb_substr($customer->name ?: 'C', 0, 1)) }}</span>
                                <span><span class="d-block fw-semibold">{{ $customer->name ?: 'Customer' }}</span><span class="d-block small text-body-secondary text-break">{{ $customer->email }}</span></span>
                            </a>
                        </td>
                        <td>@if ($customer->mobile)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $customer->mobile) }}" class="text-body text-nowrap">{{ $customer->mobile }}</a>@else-@endif</td>
                        <td>
                            @php $did = array_filter(['pooja' => $customer->pooja_count, 'priest' => $customer->priest_count, 'store' => $customer->order_count, 'donation' => $customer->donation_count]); @endphp
                            <div class="d-flex flex-wrap column-gap-3 row-gap-1">
                                @forelse ($did as $part => $count)
                                    <span class="d-inline-flex align-items-center gap-1 text-nowrap"><span class="pg-key pg-fill-{{ $part }}"></span><strong>{{ $count }}</strong> {{ \Illuminate\Support\Str::plural(['pooja' => 'pooja', 'priest' => 'priest booking', 'store' => 'order', 'donation' => 'donation'][$part], $count) }}</span>
                                @empty
                                    <span class="text-body-secondary">Nothing yet</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="small text-body-secondary"><x-time :at="$customer->created_at" format="d M Y" /></td>
                        <td class="text-end"><a href="{{ route('admin.customers.show', $customer->id) }}" class="btn btn-sm btn-outline-primary" aria-label="Open {{ $customer->name }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="people" title="No customers found">Customers appear here when they create an account on the website.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($customers->hasPages())<div class="card-footer">{{ $customers->links() }}</div>@endif
</div>
@endsection
