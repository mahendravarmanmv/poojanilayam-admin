@extends('admin.layouts.app')
@section('title', 'Dashboard')

@section('content')
@php
    use App\Services\Admin\Money;
    use App\Support\Rupees;
    $now = now()->timezone('Asia/Kolkata');
    $greeting = $now->hour < 12 ? 'Good morning' : ($now->hour < 17 ? 'Good afternoon' : 'Good evening');
    $rangeText = strtolower($ranges[$range][0]);
    $actions = [
        ['Add pooja', 'flower1', route('admin.poojas.create')],
        ['Add product', 'tag', route('admin.products.create')],
        ['Add priest', 'person-plus', route('admin.verifications.pujaris.create')],
        ['Write horoscopes', 'stars', route('admin.horoscopes.index')],
    ];
@endphp

{{-- Welcome and the main number --}}
<section class="pg-peacock text-white rounded-4 p-3 p-sm-4 p-xl-5 mb-4" aria-label="Money received">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="h4 mb-1">{{ $greeting }}, {{ auth()->user()->name ?? 'Administrator' }}</h1>
            <p class="text-white-50 mb-0">{{ $now->format('l, d F Y') }}</p>
        </div>
        <nav class="nav nav-pills bg-black bg-opacity-25 rounded-3 p-1 small" aria-label="Time shown">
            @foreach ($ranges as $key => [$label])
                <a href="{{ route('admin.dashboard', ['range' => $key]) }}" class="nav-link py-1 px-2 px-sm-3 {{ (string) $key === $range ? 'active bg-gold text-dark fw-semibold' : 'link-light' }}" @if ((string) $key === $range) aria-current="true" @endif>{{ str_replace('Last ', '', $label) }}</a>
            @endforeach
        </nav>
    </div>
    <div class="row g-4 align-items-end">
        <div class="col-12 col-xl-5">
            <div class="text-white-50">Money received, {{ $rangeText }}</div>
            <div class="pg-hero-number fw-bold my-1">{{ Rupees::full($income['total']) }}</div>
            <div class="small"><x-change :value="$income['change']" light /></div>
        </div>
        <div class="col-12 col-xl-7">
            <dl class="row g-3 mb-0">
                @foreach ([['Received today', Rupees::full($income['today'])], ['Payments', number_format($income['count'])], ['Average payment', Rupees::full($income['average'])], ['Refunds paid', Rupees::full($income['refunded'])]] as [$label, $value])
                    <div class="col-6 col-md-3">
                        <div class="border-start border-gold border-opacity-50 border-2 ps-3">
                            <dt class="small fw-normal text-white-50">{{ $label }}</dt>
                            <dd class="fs-5 fw-semibold mb-0">{{ $value }}</dd>
                        </div>
                    </div>
                @endforeach
            </dl>
        </div>
    </div>
</section>

{{-- One card for each part of the business --}}
<div class="row g-3 mb-4">
    @foreach ($income['parts'] as $part => $info)
        @php
            $values = array_map(fn ($bar) => $bar['values'][$part], $bars);
            $highest = max($values);
            $steps = max(1, count($values) - 1);
            $path = collect($values)->map(fn ($value, $i) => ($i ? 'L' : 'M') . round($i / $steps * 100, 2) . ' ' . round(29 - ($highest > 0 ? $value / $highest * 26 : 0), 2))->implode(' ');
        @endphp
        <div class="col-6 col-xl-3">
            <a href="{{ route($info['list']) }}" class="card pg-lift border-0 shadow-sm h-100 text-body text-decoration-none">
                <span class="card-body p-3 p-md-4">
                    <span class="d-flex align-items-center gap-2 mb-2"><span class="pg-key pg-fill-{{ $part }}"></span><span class="fw-semibold">{{ $info['label'] }}</span></span>
                    <span class="d-block fs-3 fw-bold lh-sm">{{ Rupees::full($info['amount']) }}</span>
                    <span class="d-block small text-body-secondary mb-2">{{ number_format($info['count']) }} {{ $info['count'] === 1 ? 'payment' : 'payments' }}</span>
                    <svg class="pg-spark d-block mb-2" width="100%" height="32" viewBox="0 0 100 32" preserveAspectRatio="none" aria-hidden="true"><path class="pg-fill-{{ $part }}" d="{{ $path }}" /></svg>
                    <span class="d-block small"><x-change :value="$info['change']" /></span>
                </span>
            </a>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    {{-- Income chart --}}
    <div class="col-12 col-xl-8">
        <section class="card border-0 shadow-sm h-100" aria-labelledby="incomeTitle">
            <div class="card-body p-3 p-md-4">
                <h2 class="h5 mb-3" id="incomeTitle">Money received per {{ $ranges[$range][2] }}</h2>
                @if ($income['total'] > 0)
                    @include('admin.dashboard._income-chart')
                @else
                    <x-empty icon="bar-chart" title="No payments received in the {{ $rangeText }}">New payments appear here as soon as they are paid.</x-empty>
                @endif
            </div>
        </section>
    </div>

    {{-- Waiting for the team --}}
    <div class="col-12 col-xl-4">
        <section class="card border-0 shadow-sm h-100" aria-labelledby="jobsTitle">
            <div class="card-body p-3 p-md-4">
                <h2 class="h5 mb-3" id="jobsTitle">Waiting for you</h2>
                @forelse ($jobs as $job)
                    <a href="{{ $job['url'] }}" class="d-flex align-items-center gap-3 text-body text-decoration-none rounded-3 p-2 mx-n2 pg-row">
                        <span class="pg-icon bg-{{ $job['tone'] }}-subtle text-{{ $job['tone'] }}-emphasis"><i class="bi bi-{{ $job['icon'] }}"></i></span>
                        <span class="flex-grow-1"><span class="d-block fw-semibold">{{ $job['count'] }} {{ $job['text'] }}</span><span class="d-block small text-body-secondary">{{ $job['note'] }}</span></span>
                        <i class="bi bi-chevron-right small text-body-secondary"></i>
                    </a>
                @empty
                    <x-empty icon="check2-circle" title="All done">Nothing is waiting for you.</x-empty>
                @endforelse
            </div>
        </section>
    </div>
</div>

<div class="row g-3 mb-4">
    {{-- Next 7 days --}}
    <div class="col-12 col-xl-7">
        <section class="card border-0 shadow-sm h-100" aria-labelledby="weekTitle">
            <div class="card-body p-3 p-md-4">
                <h2 class="h5 mb-3" id="weekTitle">Poojas in the next 7 days</h2>
                <div class="d-flex gap-1 gap-sm-2 mb-3">
                    @foreach ($week['days'] as $day)
                        <div class="flex-fill w-0 text-center rounded-3 py-2 {{ $day['count'] ? 'bg-primary text-white' : 'bg-body-tertiary' }}">
                            <div class="small {{ $day['count'] ? 'text-white-50' : 'text-body-secondary' }}">{{ $loop->first ? 'Today' : $day['day']->format('D') }}</div>
                            <div class="fs-5 fw-semibold lh-sm">{{ $day['day']->format('d') }}</div>
                            <div class="small">{{ $day['count'] ?: '-' }}<span class="visually-hidden"> booked</span></div>
                        </div>
                    @endforeach
                </div>
                @forelse ($week['visits']->take(6) as $visit)
                    <a href="{{ $visit->url }}" class="d-flex align-items-center gap-3 text-body text-decoration-none rounded-3 p-2 mx-n2 pg-row">
                        <span class="text-nowrap small"><span class="d-block fw-semibold">{{ \Illuminate\Support\Carbon::parse($visit->at)->format('d M') }}</span><span class="text-body-secondary">{{ \Illuminate\Support\Carbon::parse($visit->at)->format('h:i A') }}</span></span>
                        <span class="flex-grow-1 border-start border-2 ps-3 overflow-hidden"><span class="d-block fw-semibold text-truncate">{{ $visit->title ?: 'Pooja' }}</span><span class="d-block small text-body-secondary text-truncate">{{ $visit->customer ?: 'Devotee' }}</span></span>
                        @if ($visit->priest)
                            <span class="small text-body-secondary text-end d-none d-sm-block">{{ $visit->priest }}</span>
                        @else
                            <x-status tone="warning">No priest yet</x-status>
                        @endif
                    </a>
                @empty
                    <x-empty icon="calendar2-check" title="No poojas booked for this week">Confirmed pooja and priest bookings appear here.</x-empty>
                @endforelse
                @if ($week['visits']->count() > 6)
                    <p class="small text-body-secondary mb-0 mt-2">And {{ $week['visits']->count() - 6 }} more this week.</p>
                @endif
            </div>
        </section>
    </div>

    {{-- What customers choose --}}
    <div class="col-12 col-xl-5">
        <section class="card border-0 shadow-sm h-100" aria-labelledby="topTitle">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h2 class="h5 mb-0" id="topTitle">Customers choose most</h2>
                    <ul class="nav nav-pills small" role="tablist">
                        @foreach ($favourites as $part => [$label])
                            <li class="nav-item" role="presentation"><button type="button" class="nav-link py-1 px-2 {{ $loop->first ? 'active' : '' }}" id="top-{{ $part }}-tab" data-bs-toggle="pill" data-bs-target="#top-{{ $part }}" role="tab" aria-controls="top-{{ $part }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button></li>
                        @endforeach
                    </ul>
                </div>
                <div class="tab-content">
                    @foreach ($favourites as $part => [$label, $unit, $items])
                        <div class="tab-pane {{ $loop->first ? 'show active' : '' }}" id="top-{{ $part }}" role="tabpanel" aria-labelledby="top-{{ $part }}-tab">
                            @forelse ($items as $item)
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between gap-3"><span class="fw-semibold text-truncate">{{ $item->name }}</span><span class="fw-semibold">{{ Rupees::full($item->amount) }}</span></div>
                                    <svg width="100%" height="8" class="d-block my-1" aria-hidden="true"><rect width="100%" height="8" rx="4" class="pg-track" /><rect width="{{ round($item->amount / max(1, $items->max('amount')) * 100, 1) }}%" height="8" rx="4" class="pg-fill-{{ $part }} pg-nostroke" /></svg>
                                    <div class="small text-body-secondary">{{ number_format($item->total) }} {{ $unit === 'bookings' && (int) $item->total === 1 ? 'booking' : $unit }}</div>
                                </div>
                            @empty
                                <x-empty icon="trophy" title="Nothing sold in the {{ $rangeText }}" />
                            @endforelse
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </div>
</div>

<div class="row g-3 mb-4">
    {{-- Newest payments of every kind --}}
    <div class="col-12 col-xl-12 col-xxl-8">
        <section class="card border-0 shadow-sm h-100" aria-labelledby="latestTitle">
            <div class="d-flex justify-content-between align-items-center gap-2 p-3 px-md-4 pt-md-4">
                <h2 class="h5 mb-0" id="latestTitle">Latest bookings, orders and donations</h2>
                <a href="{{ route('admin.payments.index') }}" class="fw-semibold small text-nowrap">All payments</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Reference</th><th>Customer</th><th class="text-end">Amount</th><th>Payment</th><th>When</th></tr></thead>
                    <tbody>
                        @forelse ($latest as $row)
                            <tr>
                                <td>
                                    <a href="{{ route(Money::PARTS[$row->part]['route'], $row->item_id) }}" class="d-flex align-items-center gap-2 fw-semibold text-body"><span class="pg-key pg-fill-{{ $row->part }}"></span><span class="text-nowrap">{{ $row->reference }}<span class="d-block small fw-normal text-body-secondary">{{ Money::PARTS[$row->part]['one'] }}</span></span></a>
                                </td>
                                <td>{{ $row->customer ?: 'Guest' }}</td>
                                <td class="text-end fw-semibold">{{ Rupees::full($row->amount, 2) }}</td>
                                <td>@if ($row->gateway === 'cod' && $row->state === 'pending')<x-status tone="info">Cash on delivery</x-status>@else<x-status :value="$row->state">{{ Money::STATES[$row->state] }}</x-status>@endif</td>
                                @php $when = \Illuminate\Support\Carbon::parse($row->created_at, 'UTC')->timezone('Asia/Kolkata'); @endphp
                                <td class="text-body-secondary small"><span><span class="text-nowrap">{{ $when->format('d M') }},</span> <span class="text-nowrap">{{ $when->format('h:i A') }}</span></span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty title="No bookings, orders or donations yet" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div class="col-12 col-xxl-4 d-flex flex-column flex-xl-row flex-xxl-column gap-3">
        {{-- Online payments --}}
        <section class="card border-0 shadow-sm flex-fill" aria-labelledby="healthTitle">
            <div class="card-body p-3 p-md-4">
                <h2 class="h5 mb-3" id="healthTitle">Online payments</h2>
                @if ($health['rate'] === null)
                    <x-empty icon="credit-card" title="No online payments in the {{ $rangeText }}" class="py-3" />
                @else
                    <div class="d-flex align-items-baseline gap-2 mb-2"><span class="fs-2 fw-bold lh-1">{{ $health['rate'] }}%</span><span class="text-body-secondary">went through</span></div>
                    @php $online = max(1, $health['paid'] + $health['pending'] + $health['failed']); $from = 0; @endphp
                    <svg width="100%" height="10" class="d-block rounded-pill mb-3" aria-hidden="true">
                        @foreach (['paid' => 'success', 'pending' => 'warning', 'failed' => 'danger'] as $state => $tone)
                            <rect x="{{ round($from, 2) }}%" width="{{ round($health[$state] / $online * 100, 2) }}%" height="10" class="text-{{ $tone }}" fill="currentColor" />
                            @php $from += $health[$state] / $online * 100; @endphp
                        @endforeach
                    </svg>
                    @foreach (['paid' => ['success', 'Paid'], 'pending' => ['warning', 'Not finished'], 'failed' => ['danger', 'Failed']] as $state => [$tone, $label])
                        <a href="{{ route('admin.payments.index', ['state' => $state]) }}" class="d-flex justify-content-between text-body py-1"><span><i class="bi bi-circle-fill pg-dot text-{{ $tone }} me-2"></i>{{ $label }}</span><span class="fw-semibold">{{ number_format($health[$state]) }}</span></a>
                    @endforeach
                @endif
            </div>
        </section>
        {{-- Customers --}}
        <section class="card border-0 shadow-sm flex-fill" aria-labelledby="customersTitle">
            <div class="card-body p-3 p-md-4">
                <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 mb-0" id="customersTitle">Customers</h2><a href="{{ route('admin.customers.index') }}" class="fw-semibold small">See all</a></div>
                <div class="d-flex gap-4">
                    <div><div class="fs-3 fw-bold lh-sm">{{ number_format($customers['new']) }}</div><div class="small text-body-secondary">new, {{ $rangeText }}</div></div>
                    <div><div class="fs-3 fw-bold lh-sm">{{ number_format($customers['total']) }}</div><div class="small text-body-secondary">in total</div></div>
                    <div><div class="fs-3 fw-bold lh-sm">{{ number_format($website['subscribers']) }}</div><div class="small text-body-secondary">newsletter</div></div>
                </div>
            </div>
        </section>
        {{-- Shortcuts --}}
        <nav class="card border-0 shadow-sm flex-xl-fill flex-xxl-grow-0" aria-label="Quick actions">
            <div class="card-body p-3 p-md-4">
                <h2 class="h5 mb-3">Quick actions</h2>
                <div class="row g-2">
                    @foreach ($actions as [$label, $icon, $url])
                        <div class="col-6"><a href="{{ $url }}" class="d-flex flex-column gap-2 h-100 rounded-3 bg-body-tertiary text-body fw-semibold p-3 pg-lift"><i class="bi bi-{{ $icon }} fs-5 text-primary"></i>{{ $label }}</a></div>
                    @endforeach
                </div>
            </div>
        </nav>
    </div>
</div>

{{-- What customers can see and book on the website now --}}
<section class="mb-4" aria-labelledby="websiteTitle">
    <h2 class="h5 mb-3" id="websiteTitle">On the website now</h2>
    <div class="row g-3">
        @foreach ([
            ['Poojas', number_format($website['poojas']), $website['poojas_without_dates'] ? $website['poojas_without_dates'] . ' without dates to book' : 'All have dates to book', $website['poojas_without_dates'] > 0, 'flower1', route('admin.pooja-availability.index')],
            ['Priests', number_format($website['priests']), $website['priests_without_service'] ? $website['priests_without_service'] . ' without services' : 'All can be booked', $website['priests_without_service'] > 0, 'person-badge', route('admin.verifications.pujaris.index')],
            ['Products', number_format($website['products']), $website['sold_out'] ? $website['sold_out'] . ' sold out' : ($website['low_stock'] ? $website['low_stock'] . ' almost sold out' : 'All in stock'), $website['sold_out'] + $website['low_stock'] > 0, 'tags', route('admin.products.index', $website['sold_out'] ? ['stock' => 'out'] : ($website['low_stock'] ? ['stock' => 'low'] : []))],
            ['Horoscopes', $website['horoscope_days'] . ' of 7', $website['horoscope_days'] < 7 ? 'days ready this week' : 'days ready, week complete', $website['horoscope_days'] < 7, 'stars', route('admin.horoscopes.index')],
            ['Rating', $website['rating'] ? $website['rating'] . ' / 5' : '-', $website['reviews'] === 1 ? '1 published review' : $website['reviews'] . ' published reviews', false, 'star', route('admin.reviews.index')],
        ] as [$label, $value, $note, $warn, $icon, $url])
            <div class="col-6 col-md-4 col-xl">
                <a href="{{ $url }}" class="card pg-lift border-0 shadow-sm h-100 text-body text-decoration-none">
                    <span class="card-body p-3">
                        <span class="d-flex justify-content-between align-items-center text-body-secondary"><span>{{ $label }}</span><i class="bi bi-{{ $icon }}"></i></span>
                        <span class="d-block fs-4 fw-bold">{{ $value }}</span>
                        <span class="d-block small {{ $warn ? 'text-warning-emphasis fw-semibold' : 'text-body-secondary' }}">@if ($warn)<i class="bi bi-exclamation-circle me-1"></i>@endif{{ $note }}</span>
                    </span>
                </a>
            </div>
        @endforeach
    </div>
</section>

{{-- Website visitors: loaded after the page, so waiting for Google never delays the dashboard --}}
<section class="mb-4" aria-labelledby="visitorsTitle">
    <h2 class="h5 mb-3" id="visitorsTitle">Website Visitors</h2>
    <div data-visitors-url="{{ route('admin.dashboard.visitors') }}" data-online-url="{{ route('admin.dashboard.visitors.online') }}" aria-busy="true">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 d-flex align-items-center gap-3 text-body-secondary">
                <span class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span> Loading visitor numbers...
            </div>
        </div>
    </div>
</section>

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
            const word = box.querySelector('[data-online-word]');
            if (word && online.now !== null) word.textContent = Number(online.now) === 1 ? 'visitor' : 'visitors';
        } catch {
            // Keep the last number; the next minute tries again.
        }
    };

    load(box.dataset.visitorsUrl, 'text').then((html) => {
        box.innerHTML = html;
        if (box.querySelector('[data-online-now]')) setInterval(refreshOnline, 60000);
    }).catch(() => {
        box.innerHTML = '<div class="alert alert-warning border-0 shadow-sm mb-0">Visitor numbers could not be loaded. Please reload the page.</div>';
    }).finally(() => box.setAttribute('aria-busy', 'false'));
})();
</script>
@endpush
