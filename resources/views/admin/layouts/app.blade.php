<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin Portal') - Pooja Nilayam</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        .admin-sidebar {
            width: 260px;
            min-width: 260px;
            min-height: 100vh;
        }
        .admin-sidebar .nav-link {
            border-radius: .375rem;
            white-space: normal;
        }
        @media (max-width: 991.98px) {
            .admin-sidebar {
                min-height: auto;
                width: 100%;
                min-width: 0;
            }
            .admin-sidebar .nav {
                width: 100%;
            }
        }
    </style>
</head>
<body class="bg-light">
<div class="d-flex flex-column flex-lg-row min-vh-100">

<button class="btn btn-dark d-lg-none align-self-start ms-0 mb-3 px-3 py-2"
        type="button"
        data-bs-toggle="collapse"
        data-bs-target="#adminSidebar"
        aria-controls="adminSidebar"
        aria-expanded="false">
    <i class="bi bi-list me-2"></i> Menu
</button>
    <!-- Sidebar -->
    <aside id="adminSidebar" class="admin-sidebar collapse d-lg-flex bg-dark text-white p-3 flex-column flex-shrink-0 shadow-sm">
        <a href="{{ route('admin.dashboard') }}" class="d-flex align-items-center mb-3 mb-md-4 text-white text-decoration-none">
            <i class="bi bi-shield-lock-fill fs-3 text-warning me-2"></i>
            <span class="fs-5 fw-bold tracking-wide">Pooja Nilayam Admin</span>
        </a>
        <hr class="border-secondary mt-0 mb-3">
        
        <ul class="nav nav-pills flex-column mb-auto gap-1">
            <li class="nav-item">
                <a href="{{ route('admin.dashboard') }}" class="nav-link text-white {{ request()->routeIs('admin.dashboard') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-speedometer2 me-2"></i> Dashboard
                </a>
            </li>
            <li>
                <a href="{{ route('admin.bookings.index') }}" class="nav-link text-white {{ request()->routeIs('admin.bookings.*') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-calendar-check me-2"></i> Pooja Bookings
                </a>
            </li>            @php $pendingRefunds = \App\Models\CustomerBookingCancellation::pendingCount(); @endphp
            <li>
                <a href="{{ route('admin.cancellations.index') }}" class="nav-link text-white d-flex align-items-center {{ request()->routeIs('admin.cancellations.*') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-arrow-counterclockwise me-2"></i> Cancellations &amp; Refunds
                    @if ($pendingRefunds > 0)<span class="badge rounded-pill bg-warning text-dark ms-auto" title="Refunds to pay">{{ $pendingRefunds }}</span>@endif
                </a>
            </li>
            @php
            $priestsMenuActive = request()->routeIs(
            'admin.verifications.pujaris.*',
            'admin.priest-bookings.*',
            'admin.priests-page.*'
            );
            @endphp

            <li class="nav-item">
            <button
            class="nav-link text-white w-100 text-start d-flex align-items-center {{ $priestsMenuActive ? 'active bg-primary' : '' }}"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#adminPriestsSubmenu"
            aria-expanded="{{ $priestsMenuActive ? 'true' : 'false' }}"
            aria-controls="adminPriestsSubmenu">

            <i class="bi bi-people me-2"></i>
            <span>Priests</span>
            <i class="bi bi-chevron-down ms-auto small"></i>
            </button>

            <div class="collapse {{ $priestsMenuActive ? 'show' : '' }}" id="adminPriestsSubmenu">
            <ul class="nav flex-column ms-2 mt-1 ps-2 border-start border-secondary">

            <li class="nav-item">
            <a href="{{ route('admin.verifications.pujaris.index') }}"
            class="nav-link text-white {{ request()->routeIs('admin.verifications.pujaris.*') ? 'active bg-primary' : '' }}">
            <i class="bi bi-person-badge me-2"></i> Manage Priests
            </a>
            </li>

            <li class="nav-item">
            <a href="{{ route('admin.priest-bookings.index') }}"
            class="nav-link text-white {{ request()->routeIs('admin.priest-bookings.*') ? 'active bg-primary' : '' }}">
            <i class="bi bi-person-check me-2"></i> Priest Bookings
            </a>
            </li>

            <li class="nav-item">
            <a href="{{ route('admin.priests-page.edit') }}"
            class="nav-link text-white {{ request()->routeIs('admin.priests-page.*') ? 'active bg-primary' : '' }}">
            <i class="bi bi-layout-text-window me-2"></i> Page Content
            </a>
            </li>

            </ul>
            </div>
            </li>
            
            @php
            $poojaMenuActive = request()->routeIs(
            'admin.poojas.*',
            'admin.pooja-categories.*',
            'admin.gods.*',
            'admin.pooja-availability.*',
            'admin.pooja-addons.*'
            );
            @endphp

            <li class="nav-item">
            <button
            class="nav-link text-white w-100 text-start d-flex align-items-center {{ $poojaMenuActive ? 'active bg-primary' : '' }}"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#adminPoojaSubmenu"
            aria-expanded="{{ $poojaMenuActive ? 'true' : 'false' }}"
            aria-controls="adminPoojaSubmenu">

            <i class="bi bi-flower1 me-2"></i>
            <span>Pooja</span>
            <i class="bi bi-chevron-down ms-auto small"></i>
            </button>

            <div class="collapse {{ $poojaMenuActive ? 'show' : '' }}" id="adminPoojaSubmenu">
            <ul class="nav flex-column ms-2 mt-1 ps-2 border-start border-secondary">

            <li class="nav-item">
            <a href="{{ route('admin.poojas.index') }}"
            class="nav-link text-white {{ request()->routeIs('admin.poojas.*') ? 'active bg-primary' : '' }}">
            <i class="bi bi-flower1 me-2"></i> Manage Poojas
            </a>
            </li>

            <li class="nav-item">
            <a href="{{ route('admin.pooja-categories.index') }}"
            class="nav-link text-white {{ request()->routeIs('admin.pooja-categories.*') ? 'active bg-primary' : '' }}">
            <i class="bi bi-folder2-open me-2"></i> Pooja Categories
            </a>
            </li>

            <li class="nav-item">
            <a href="{{ route('admin.gods.index') }}"
            class="nav-link text-white {{ request()->routeIs('admin.gods.*') ? 'active bg-primary' : '' }}">
            <i class="bi bi-bank me-2"></i> Pooja Deities
            </a>
            </li>

            <li class="nav-item">
            <a href="{{ route('admin.pooja-availability.index') }}"
            class="nav-link text-white {{ request()->routeIs('admin.pooja-availability.*') ? 'active bg-primary' : '' }}">
            <i class="bi bi-calendar2-week me-2"></i> Pooja Availability
            </a>
            </li>

            <li class="nav-item">
            <a href="{{ route('admin.pooja-addons.index') }}"
            class="nav-link text-white {{ request()->routeIs('admin.pooja-addons.*') ? 'active bg-primary' : '' }}">
            <i class="bi bi-plus-circle me-2"></i> Pooja Add-ons
            </a>
            </li>

            </ul>
            </div>
            </li>


            @php
                $storeMenuActive = request()->routeIs(
                    'admin.orders.*',
                    'admin.products.*',
                    'admin.product-categories.*',
                    'admin.store-settings.*'
                );
            @endphp
            <li class="nav-item">
                <button
                    class="nav-link text-white w-100 text-start d-flex align-items-center {{ $storeMenuActive ? 'active bg-primary' : '' }}"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#adminStoreSubmenu"
                    aria-expanded="{{ $storeMenuActive ? 'true' : 'false' }}"
                    aria-controls="adminStoreSubmenu">
                    <i class="bi bi-shop me-2"></i>
                    <span>Store</span>
                    <i class="bi bi-chevron-down ms-auto small"></i>
                </button>

                <div class="collapse {{ $storeMenuActive ? 'show' : '' }}" id="adminStoreSubmenu">
                    <ul class="nav flex-column ms-2 mt-1 ps-2 border-start border-secondary">
                        <li class="nav-item">
                            <a href="{{ route('admin.orders.index') }}"
                               class="nav-link text-white {{ request()->routeIs('admin.orders.*') ? 'active bg-primary' : '' }}">
                                <i class="bi bi-box-seam me-2"></i> Store Orders
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('admin.products.index') }}"
                               class="nav-link text-white {{ request()->routeIs('admin.products.*') ? 'active bg-primary' : '' }}">
                                <i class="bi bi-tags me-2"></i> Manage Store
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('admin.product-categories.index') }}"
                               class="nav-link text-white {{ request()->routeIs('admin.product-categories.*') ? 'active bg-primary' : '' }}">
                                <i class="bi bi-grid me-2"></i> Store Categories
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('admin.store-settings.edit') }}"
                               class="nav-link text-white {{ request()->routeIs('admin.store-settings.*') ? 'active bg-primary' : '' }}">
                                <i class="bi bi-gear me-2"></i> Store Settings
                            </a>
                        </li>
                    </ul>
                </div>
            </li>
            
            <li>
                <a href="{{ route('admin.donations.index') }}" class="nav-link text-white {{ request()->routeIs('admin.donations.*') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-heart-fill me-2"></i> Donations
                </a>
            </li>
			<li>
			<a href="{{ route('admin.taxes.index') }}"
			class="nav-link text-white {{ request()->routeIs('admin.taxes.*') ? 'active bg-primary' : '' }}">
			<i class="bi bi-percent me-2"></i> Tax Management
			</a>
			</li>
            {{-- <li>
                <a href="{{ route('admin.temples.index') }}" class="nav-link text-white {{ request()->routeIs('admin.temples.*') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-bank me-2"></i> Temples
                </a>
            </li> --}}
            @php
                $astrologyMenuActive = request()->routeIs('admin.astrology.*', 'admin.horoscopes.*', 'admin.zodiac-signs.*', 'admin.astrology-page.*');
            @endphp
            <li class="nav-item">
                <button
                    class="nav-link text-white w-100 text-start d-flex align-items-center {{ $astrologyMenuActive ? 'active bg-primary' : '' }}"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#adminAstrologySubmenu"
                    aria-expanded="{{ $astrologyMenuActive ? 'true' : 'false' }}"
                    aria-controls="adminAstrologySubmenu">
                    <i class="bi bi-stars me-2"></i>
                    <span>Astrology</span>
                    <i class="bi bi-chevron-down ms-auto small"></i>
                </button>

                <div class="collapse {{ $astrologyMenuActive ? 'show' : '' }}" id="adminAstrologySubmenu">
                    <ul class="nav flex-column ms-2 mt-1 ps-2 border-start border-secondary">
                        <li class="nav-item">
                            <a href="{{ route('admin.horoscopes.index') }}"
                               class="nav-link text-white {{ request()->routeIs('admin.horoscopes.*') ? 'active bg-primary' : '' }}">
                                <i class="bi bi-calendar3 me-2"></i> Daily Horoscopes
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('admin.zodiac-signs.index') }}"
                               class="nav-link text-white {{ request()->routeIs('admin.zodiac-signs.*') ? 'active bg-primary' : '' }}">
                                <i class="bi bi-moon-stars me-2"></i> Zodiac Signs
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('admin.astrology-page.edit') }}"
                               class="nav-link text-white {{ request()->routeIs('admin.astrology-page.*') ? 'active bg-primary' : '' }}">
                                <i class="bi bi-layout-text-window me-2"></i> Page Content
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('admin.astrology.index') }}"
                               class="nav-link text-white {{ request()->routeIs('admin.astrology.*') ? 'active bg-primary' : '' }}">
                                <i class="bi bi-headset me-2"></i> Consultations
                            </a>
                        </li>
                    </ul>
                </div>
            </li>
            {{-- <li>
                <a href="{{ route('admin.digital-poojas.index') }}" class="nav-link text-white {{ request()->routeIs('admin.digital-poojas.*') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-camera-video me-2"></i> Digital & Live Poojas
                </a>
            </li> --}}
            {{-- <li>
                <a href="{{ route('admin.settlements.index') }}" class="nav-link text-white {{ request()->routeIs('admin.settlements.*') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-wallet2 me-2"></i> Finance & Payouts
                </a>
            </li>
            <li>
                <a href="{{ route('admin.support.index') }}" class="nav-link text-white {{ request()->routeIs('admin.support.*') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-headset me-2"></i> Support Tickets
                </a>
            </li>
            <li>
                <a href="{{ route('admin.cms.banners') }}" class="nav-link text-white {{ request()->routeIs('admin.cms.*') ? 'active bg-primary' : '' }}">
                    <i class="bi bi-window-sidebar me-2"></i> CMS Banners
                </a>
            </li> --}}
        </ul>

        <hr class="border-secondary mt-3 mb-3">
        <div class="d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center">
                <i class="bi bi-person-circle fs-4 me-2 text-secondary"></i>
                <span class="small fw-semibold text-truncate" style="max-width: 120px;">{{ auth()->user()->name ?? 'Administrator' }}</span>
            </div>
            <form action="{{ route('admin.logout') }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger" title="Logout">
                    <i class="bi bi-box-arrow-right"></i>
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="flex-grow-1 p-3 p-md-4 overflow-auto">
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
		
		@if(session('error'))
		<div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
		<i class="bi bi-exclamation-triangle-fill me-2"></i>
		{{ session('error') }}
		<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
		</div>
		@endif

        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>Please check the errors below:</strong>
                <ul class="mb-0 mt-1 small">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @yield('content')
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

@stack('scripts')

</body>
</html>