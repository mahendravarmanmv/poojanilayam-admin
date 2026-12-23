<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin Portal') - Pooja Go</title>
    @vite('resources/scss/admin.scss')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">
</head>
<body class="bg-body-tertiary">
@php
    $pendingRefunds = \App\Models\CustomerBookingCancellation::pendingCount();
    $pendingReviews = \App\Models\Review::pendingCount();
    $adminName = auth()->user()->name ?? 'Administrator';
    $websiteUrl = rtrim((string) config('store.frontend_url'), '/');

    // Sidebar menu, grouped in sections. Items with 'children' open as a collapsible sub-menu.
    $menu = [
        'Overview' => [
            ['label' => 'Dashboard', 'icon' => 'speedometer2', 'route' => 'admin.dashboard', 'active' => ['admin.dashboard']],
        ],
        'Bookings' => [
            ['label' => 'Cancellations & Refunds', 'icon' => 'arrow-counterclockwise', 'route' => 'admin.cancellations.index', 'active' => ['admin.cancellations.*'], 'badge' => $pendingRefunds, 'badgeTitle' => 'Refunds to pay'],
            ['label' => 'Reviews & Ratings', 'icon' => 'star-half', 'route' => 'admin.reviews.index', 'active' => ['admin.reviews.*'], 'badge' => $pendingReviews, 'badgeTitle' => 'Reviews to approve'],
        ],
        'Manage' => [
            ['label' => 'Priests', 'icon' => 'people', 'id' => 'adminPriestsSubmenu', 'children' => [
                ['label' => 'Manage Priests', 'icon' => 'person-badge', 'route' => 'admin.verifications.pujaris.index', 'active' => ['admin.verifications.pujaris.*']],
                ['label' => 'Priest Bookings', 'icon' => 'person-check', 'route' => 'admin.priest-bookings.index', 'active' => ['admin.priest-bookings.*']],
                ['label' => 'Page Content', 'icon' => 'layout-text-window', 'route' => 'admin.priests-page.edit', 'active' => ['admin.priests-page.*']],
            ]],
            ['label' => 'Pooja', 'icon' => 'flower1', 'id' => 'adminPoojaSubmenu', 'children' => [
                ['label' => 'Manage Poojas', 'icon' => 'flower1', 'route' => 'admin.poojas.index', 'active' => ['admin.poojas.*']],
                ['label' => 'Pooja Bookings', 'icon' => 'calendar-check', 'route' => 'admin.bookings.index', 'active' => ['admin.bookings.*']],
                ['label' => 'Pooja Categories', 'icon' => 'folder2-open', 'route' => 'admin.pooja-categories.index', 'active' => ['admin.pooja-categories.*']],
                ['label' => 'Pooja Deities', 'icon' => 'bank', 'route' => 'admin.gods.index', 'active' => ['admin.gods.*']],
                ['label' => 'Pooja Availability', 'icon' => 'calendar2-week', 'route' => 'admin.pooja-availability.index', 'active' => ['admin.pooja-availability.*']],
                ['label' => 'Pooja Add-ons', 'icon' => 'plus-circle', 'route' => 'admin.pooja-addons.index', 'active' => ['admin.pooja-addons.*']],
            ]],
            ['label' => 'Store', 'icon' => 'shop', 'id' => 'adminStoreSubmenu', 'children' => [
                ['label' => 'Store Orders', 'icon' => 'box-seam', 'route' => 'admin.orders.index', 'active' => ['admin.orders.*']],
                ['label' => 'Manage Store', 'icon' => 'tags', 'route' => 'admin.products.index', 'active' => ['admin.products.*']],
                ['label' => 'Store Categories', 'icon' => 'grid', 'route' => 'admin.product-categories.index', 'active' => ['admin.product-categories.*']],
                ['label' => 'Store Settings', 'icon' => 'gear', 'route' => 'admin.store-settings.edit', 'active' => ['admin.store-settings.*']],
            ]],
            ['label' => 'Astrology', 'icon' => 'stars', 'id' => 'adminAstrologySubmenu', 'children' => [
                ['label' => 'Daily Horoscopes', 'icon' => 'calendar3', 'route' => 'admin.horoscopes.index', 'active' => ['admin.horoscopes.*']],
                ['label' => 'Zodiac Signs', 'icon' => 'moon-stars', 'route' => 'admin.zodiac-signs.index', 'active' => ['admin.zodiac-signs.*']],
                ['label' => 'Page Content', 'icon' => 'layout-text-window', 'route' => 'admin.astrology-page.edit', 'active' => ['admin.astrology-page.*']],
                ['label' => 'Consultations', 'icon' => 'headset', 'route' => 'admin.astrology.index', 'active' => ['admin.astrology.*']],
            ]],
        ],
        'Finance' => [
            ['label' => 'Donations', 'icon' => 'heart-fill', 'route' => 'admin.donations.index', 'active' => ['admin.donations.*', 'admin.donation-types.*']],
            ['label' => 'Tax Management', 'icon' => 'percent', 'route' => 'admin.taxes.index', 'active' => ['admin.taxes.*']],
        ],
    ];
    $linkBase = 'nav-link d-flex align-items-center gap-2 rounded-3 px-3 py-2';
    $linkIdle = 'link-light link-opacity-75 link-opacity-100-hover';
    $linkActive = 'active bg-gold text-dark fw-semibold shadow-sm';
@endphp

<div class="container-fluid">
    <div class="row">
        {{-- Sidebar: slide-in drawer below 992px, sticky column from 992px up --}}
        <div class="col-12 col-lg-3 col-xl-2 px-0">
            <aside id="adminSidebar" class="offcanvas-lg offcanvas-start bg-primary sticky-lg-top vh-100 border-0" tabindex="-1" aria-labelledby="adminSidebarLabel" data-bs-theme="dark">
                <div class="d-flex flex-column h-100 w-100 bg-primary bg-gradient text-white">
                    <div class="d-flex align-items-center gap-2 px-3 py-3 border-bottom border-white border-opacity-10">
                        <a href="{{ route('admin.dashboard') }}" class="d-flex align-items-center gap-2 text-white text-decoration-none flex-grow-1 overflow-hidden">
                            <span class="d-inline-flex align-items-center justify-content-center bg-gold text-dark rounded-3 p-2 lh-1 fs-5 shadow-sm"><i class="bi bi-flower1"></i></span>
                            <span class="overflow-hidden">
                                <span id="adminSidebarLabel" class="d-block fw-bold lh-sm text-truncate">Pooja Go</span>
                                <span class="d-block small text-gold text-uppercase fw-semibold lh-sm">Admin portal</span>
                            </span>
                        </a>
                        <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#adminSidebar" aria-label="Close menu"></button>
                    </div>

                    <nav class="flex-grow-1 overflow-y-auto px-2 pb-3" aria-label="Admin menu">
                        @foreach ($menu as $section => $items)
                            <div class="small text-uppercase fw-semibold text-white-50 px-3 pt-3 pb-1">{{ $section }}</div>
                            <ul class="nav nav-pills flex-column gap-1">
                                @foreach ($items as $item)
                                    @if (isset($item['children']))
                                        @php $groupActive = request()->routeIs(...collect($item['children'])->pluck('active')->flatten()->all()); @endphp
                                        <li class="nav-item">
                                            <button type="button"
                                                    class="{{ $linkBase }} w-100 text-start border-0 {{ $groupActive ? 'bg-white bg-opacity-10 text-white fw-semibold' : 'bg-transparent ' . $linkIdle }}"
                                                    data-bs-toggle="collapse"
                                                    data-bs-target="#{{ $item['id'] }}"
                                                    aria-expanded="{{ $groupActive ? 'true' : 'false' }}"
                                                    aria-controls="{{ $item['id'] }}">
                                                <i class="bi bi-{{ $item['icon'] }} text-gold"></i>
                                                <span>{{ $item['label'] }}</span>
                                                <i class="bi bi-chevron-down ms-auto small"></i>
                                            </button>
                                            <div class="collapse {{ $groupActive ? 'show' : '' }}" id="{{ $item['id'] }}">
                                                <ul class="nav nav-pills flex-column gap-1 ms-4 my-1 ps-2 border-start border-gold border-opacity-25">
                                                    @foreach ($item['children'] as $child)
                                                        @php $childActive = request()->routeIs(...$child['active']); @endphp
                                                        <li class="nav-item">
                                                            <a href="{{ route($child['route']) }}" class="{{ $linkBase }} small py-1 {{ $childActive ? $linkActive : $linkIdle }}" @if ($childActive) aria-current="page" @endif>
                                                                <i class="bi bi-{{ $child['icon'] }}"></i> {{ $child['label'] }}
                                                            </a>
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </li>
                                    @else
                                        @php $itemActive = request()->routeIs(...$item['active']); @endphp
                                        <li class="nav-item">
                                            <a href="{{ route($item['route']) }}" class="{{ $linkBase }} {{ $itemActive ? $linkActive : $linkIdle }}" @if ($itemActive) aria-current="page" @endif>
                                                <i class="bi bi-{{ $item['icon'] }} {{ $itemActive ? '' : 'text-gold' }}"></i>
                                                <span>{{ $item['label'] }}</span>
                                                @if (!empty($item['badge']))
                                                    <span class="badge rounded-pill {{ $itemActive ? 'text-bg-primary' : 'text-bg-gold' }} ms-auto" title="{{ $item['badgeTitle'] }}">{{ $item['badge'] }}</span>
                                                @endif
                                            </a>
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                        @endforeach
                    </nav>

                    <div class="d-flex align-items-center gap-2 px-3 py-3 border-top border-white border-opacity-10 bg-black bg-opacity-25">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-gold text-dark p-2 lh-1"><i class="bi bi-person-fill"></i></span>
                        <div class="flex-grow-1 overflow-hidden lh-sm">
                            <div class="small fw-semibold text-truncate">{{ $adminName }}</div>
                            <div class="small text-white-50">Administrator</div>
                        </div>
                        <form action="{{ route('admin.logout') }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-light" title="Logout" aria-label="Logout">
                                <i class="bi bi-box-arrow-right"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </aside>
        </div>

        {{-- Main column --}}
        <div class="col-12 col-lg-9 col-xl-10 px-0 d-flex flex-column min-vh-100">
            <header class="sticky-top bg-body border-bottom shadow-sm">
                <div class="d-flex align-items-center gap-2 gap-md-3 px-3 px-lg-4 py-2">
                    <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="Open menu">
                        <i class="bi bi-list"></i>
                    </button>
                    <a href="{{ route('admin.dashboard') }}" class="d-flex d-lg-none align-items-center gap-2 text-body text-decoration-none fw-bold">
                        <span class="d-inline-flex bg-gold text-dark rounded-3 p-1 lh-1"><i class="bi bi-flower1"></i></span>
                        <span class="d-none d-sm-inline">Pooja Go</span>
                    </a>
                    <div class="d-none d-lg-block overflow-hidden">
                        <div class="small text-body-secondary lh-sm"><i class="bi bi-calendar3 me-1"></i>{{ now()->timezone('Asia/Kolkata')->format('l, d M Y') }}</div>
                        <div class="fw-semibold text-truncate lh-sm">@yield('title', 'Admin Portal')</div>
                    </div>
                    <div class="ms-auto d-flex align-items-center gap-2">
                        @if ($pendingRefunds > 0)
                            <a href="{{ route('admin.cancellations.index') }}" class="btn btn-light border position-relative" title="Refunds to pay" aria-label="{{ $pendingRefunds }} refunds to pay">
                                <i class="bi bi-bell"></i>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger">{{ $pendingRefunds }}</span>
                            </a>
                        @endif
                        <a href="{{ $websiteUrl }}" class="btn btn-light border d-none d-sm-inline-flex align-items-center gap-2" target="_blank" rel="noopener">
                            <i class="bi bi-box-arrow-up-right"></i><span class="d-none d-md-inline">View website</span>
                        </a>
                        <div class="dropdown">
                            <button class="btn btn-light border d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary p-1 lh-1"><i class="bi bi-person-fill"></i></span>
                                <span class="d-none d-md-inline small fw-semibold">{{ $adminName }}</span>
                                <i class="bi bi-chevron-down small text-body-secondary"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3">
                                <li><h6 class="dropdown-header">Signed in as {{ $adminName }}</h6></li>
                                <li class="d-sm-none"><a class="dropdown-item" href="{{ $websiteUrl }}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-2"></i>View website</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form action="{{ route('admin.logout') }}" method="POST">
                                        @csrf
                                        <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Logout</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-grow-1 p-3 p-md-4">
                @if(session('success'))
                    <div class="alert alert-success alert-dismissible fade show border-0 border-start border-4 border-success shadow-sm rounded-3" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @if(session('error'))
                    <div class="alert alert-danger alert-dismissible fade show border-0 border-start border-4 border-danger shadow-sm rounded-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @if($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show border-0 border-start border-4 border-danger shadow-sm rounded-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <strong>Please check the errors below:</strong>
                        <ul class="mb-0 mt-1 small">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @yield('content')
            </main>

            <footer class="px-3 px-lg-4 py-3 border-top bg-body small text-body-secondary d-flex flex-wrap justify-content-between gap-2">
                <span>&copy; {{ now()->year }} Pooja Go &middot; Admin portal</span>
                <span><i class="bi bi-shield-lock me-1"></i>Secure area</span>
            </footer>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

@stack('scripts')

</body>
</html>
