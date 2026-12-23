@extends('admin.layouts.app')
@section('title', 'Executive Dashboard')

@section('content')
@php
    $nowIst = now()->timezone('Asia/Kolkata');
    $greeting = $nowIst->hour < 12 ? 'Good morning' : ($nowIst->hour < 17 ? 'Good afternoon' : 'Good evening');
    $statusTone = fn ($status) => match (strtolower((string) $status)) {
        'confirmed', 'completed', 'delivered', 'paid', 'success' => 'success',
        'pending', 'pending_payment', 'payment_review', 'processing' => 'warning',
        'cancelled', 'failed', 'refunded' => 'danger',
        'shipped', 'assigned', 'scheduled' => 'info',
        default => 'secondary',
    };
    $cards = [
        ['label' => 'Pooja Bookings', 'value' => $stats['total_bookings'], 'note' => $stats['pending_bookings'] . ' Pending Allocation', 'noteIcon' => 'hourglass-split', 'icon' => 'calendar-check', 'tone' => 'primary', 'route' => 'admin.bookings.index'],
        ['label' => 'Store Orders', 'value' => $stats['total_orders'], 'note' => $stats['processing_orders'] . ' Processing', 'noteIcon' => 'gear-fill', 'icon' => 'bag-check', 'tone' => 'warning', 'route' => 'admin.orders.index'],
        ['label' => 'Pujari Verifications', 'value' => $stats['pending_pujaris'], 'note' => 'Awaiting KYC Review', 'noteIcon' => 'exclamation-circle', 'icon' => 'person-badge', 'tone' => 'primary', 'route' => 'admin.verifications.pujaris.index'],
        ['label' => 'Support Queue', 'value' => $stats['open_tickets'], 'note' => 'Open Customer Inquiries', 'noteIcon' => 'envelope-open', 'icon' => 'headset', 'tone' => 'warning', 'route' => null],
    ];
@endphp

{{-- Welcome banner --}}
<div class="bg-primary rounded-4 shadow-sm overflow-hidden mb-4">
    <div class="bg-primary bg-gradient text-white p-4 p-lg-5">
        <div class="row g-4 align-items-center">
            <div class="col-12 col-xl-7">
                <span class="badge rounded-pill text-bg-gold mb-3"><i class="bi bi-clock me-1"></i>{{ $nowIst->format('D, M d, Y - h:i A') }}</span>
                <h1 class="h2 fw-bold mb-2">{{ $greeting }}, {{ auth()->user()->name ?? 'Administrator' }}</h1>
                <p class="text-white-50 mb-4">Overview &amp; Operations: what needs your attention across bookings, the store and donations today.</p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('admin.bookings.index') }}" class="btn btn-gold fw-semibold"><i class="bi bi-calendar-check me-1"></i> Pooja Bookings</a>
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-light"><i class="bi bi-box-seam me-1"></i> Store Orders</a>
                    <a href="{{ route('admin.horoscopes.index') }}" class="btn btn-outline-light"><i class="bi bi-stars me-1"></i> Horoscopes</a>
                </div>
            </div>
            <div class="col-12 col-xl-5">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="bg-white bg-opacity-10 border border-white border-opacity-10 rounded-4 p-3 h-100">
                            <div class="small text-white-50 text-uppercase fw-semibold">Donations received</div>
                            <div class="fs-3 fw-bold text-gold text-break">₹{{ number_format((float) $stats['total_donations'], 0) }}</div>
                            <a href="{{ route('admin.donations.index') }}" class="small link-light link-opacity-75 link-opacity-100-hover">View donations <i class="bi bi-arrow-right"></i></a>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="bg-white bg-opacity-10 border border-white border-opacity-10 rounded-4 p-3 h-100">
                            <div class="small text-white-50 text-uppercase fw-semibold">Astrology sessions</div>
                            <div class="fs-3 fw-bold text-gold">{{ number_format($stats['astrology_bookings']) }}</div>
                            <a href="{{ route('admin.astrology.index') }}" class="small link-light link-opacity-75 link-opacity-100-hover">Scheduled <i class="bi bi-arrow-right"></i></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Stat cards --}}
<div class="row g-3 g-lg-4 mb-4">
    @foreach ($cards as $card)
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100 position-relative">
                <div class="card-body p-3 p-md-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-{{ $card['tone'] }}-subtle text-{{ $card['tone'] }}-emphasis p-2 fs-5 lh-1"><i class="bi bi-{{ $card['icon'] }}"></i></span>
                        @if ($card['route'])<i class="bi bi-arrow-up-right text-body-tertiary"></i>@endif
                    </div>
                    <div class="text-body-secondary small fw-semibold text-uppercase">{{ $card['label'] }}</div>
                    <div class="fs-2 fw-bold lh-sm my-1">{{ number_format($card['value']) }}</div>
                    <div class="small text-{{ $card['tone'] }}-emphasis fw-medium"><i class="bi bi-{{ $card['noteIcon'] }} me-1"></i>{{ $card['note'] }}</div>
                </div>
                @if ($card['route'])
                    <a href="{{ route($card['route']) }}" class="stretched-link" aria-label="Open {{ $card['label'] }}"></a>
                @endif
            </div>
        </div>
    @endforeach
</div>

{{-- Website visitors: loaded after the page, so waiting for Google never delays the dashboard --}}
<section class="mb-4" aria-labelledby="visitorsTitle">
    <h2 class="h5 fw-bold mb-3" id="visitorsTitle"><i class="bi bi-graph-up-arrow text-primary me-2"></i>Website Visitors</h2>
    <div data-visitors-url="{{ route('admin.dashboard.visitors') }}" data-online-url="{{ route('admin.dashboard.visitors.online') }}" aria-busy="true">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4 d-flex align-items-center gap-3 text-body-secondary">
                <span class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span> Loading visitor numbers...
            </div>
        </div>
    </div>
</section>

<div class="row g-3 g-lg-4">
    {{-- Recent bookings --}}
    <div class="col-12 col-xl-7">
        <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
            <div class="card-header bg-body border-0 pt-4 px-4 pb-3 d-flex justify-content-between align-items-center gap-2">
                <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2"><span class="d-inline-flex rounded-3 bg-primary-subtle text-primary p-2 lh-1"><i class="bi bi-calendar2-week"></i></span>Recent Pooja Bookings</h2>
                <a href="{{ route('admin.bookings.index') }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr class="small text-uppercase">
                            <th class="ps-4 text-body-secondary fw-semibold">Number</th>
                            <th class="d-none d-sm-table-cell text-body-secondary fw-semibold">Customer</th>
                            <th class="text-body-secondary fw-semibold">Pooja</th>
                            <th class="text-body-secondary fw-semibold">Status</th>
                            <th class="pe-4 text-end text-body-secondary fw-semibold">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentBookings as $b)
                        <tr>
                            <td class="ps-4 fw-semibold small text-nowrap">{{ $b->booking_id ?: '#BK-'.$b->id }}</td>
                            <td class="d-none d-sm-table-cell text-nowrap">{{ $b->devotee_name ?: ($b->customerProfile?->user?->name ?? 'Guest') }}</td>
                            <td>{{ $b->pooja?->name ?? 'Pooja' }}</td>
                            <td><span class="badge rounded-pill bg-{{ $statusTone($b->status) }}-subtle text-{{ $statusTone($b->status) }}-emphasis">{{ \App\Models\Booking::statusLabel($b->status) }}</span></td>
                            <td class="pe-4 text-end"><a href="{{ route('admin.bookings.show', $b) }}" class="btn btn-sm btn-light border" aria-label="View booking"><i class="bi bi-eye"></i></a></td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="text-center py-5 text-body-secondary"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No recent bookings recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Recent orders --}}
    <div class="col-12 col-xl-5">
        <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
            <div class="card-header bg-body border-0 pt-4 px-4 pb-3 d-flex justify-content-between align-items-center gap-2">
                <h2 class="h6 fw-bold mb-0 d-flex align-items-center gap-2"><span class="d-inline-flex rounded-3 bg-warning-subtle text-gold-emphasis p-2 lh-1"><i class="bi bi-bag-check"></i></span>Recent Store Orders</h2>
                <a href="{{ route('admin.orders.index') }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr class="small text-uppercase">
                            <th class="ps-4 text-body-secondary fw-semibold">Order No</th>
                            <th class="text-body-secondary fw-semibold">Amount</th>
                            <th class="text-body-secondary fw-semibold">Status</th>
                            <th class="pe-4 text-end text-body-secondary fw-semibold">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentOrders as $o)
                        <tr>
                            <td class="ps-4 fw-semibold small text-nowrap">{{ $o->order_number ?? '#ORD-'.$o->id }}</td>
                            <td class="text-nowrap">₹{{ number_format($o->total_amount, 2) }}</td>
                            <td><span class="badge rounded-pill bg-{{ $statusTone($o->status) }}-subtle text-{{ $statusTone($o->status) }}-emphasis">{{ ucfirst($o->status) }}</span></td>
                            <td class="pe-4 text-end"><a href="{{ route('admin.orders.show', $o) }}" class="btn btn-sm btn-light border" aria-label="View order"><i class="bi bi-eye"></i></a></td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="text-center py-5 text-body-secondary"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No store orders recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection


@push('scripts')
<script>
(() => {
    const box = document.querySelector('[data-visitors-url]');
    if (!box) return;

    const load = async (url, type) => {
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        // A redirect means the admin was signed out: do not show the login page inside the dashboard.
        if (!response.ok || response.redirected) throw new Error('unavailable');
        return response[type]();
    };

    const refreshOnline = async () => {
        if (document.hidden) return;
        try {
            const online = await load(box.dataset.onlineUrl, 'json');
            const show = (selector, value) => {
                const element = box.querySelector(selector);
                if (element && value !== null) element.textContent = Number(value).toLocaleString('en-US');
            };
            show('[data-online-now]', online.now);
            show('[data-online-half-hour]', online.half_hour);
        } catch {
            // Keep the last number; the next minute tries again.
        }
    };

    load(box.dataset.visitorsUrl, 'text').then((html) => {
        box.innerHTML = html;
        box.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((bar) => new bootstrap.Tooltip(bar));
        if (box.querySelector('[data-online-now]')) setInterval(refreshOnline, 60000);
    }).catch(() => {
        box.innerHTML = '<div class="alert alert-warning border-0 shadow-sm rounded-4 mb-0">Visitor numbers could not be loaded. Please reload the page.</div>';
    }).finally(() => box.setAttribute('aria-busy', 'false'));
})();
</script>
@endpush
