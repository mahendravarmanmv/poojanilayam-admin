<!DOCTYPE html>
<html lang="en">
<head>
    @include('admin.layouts._head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') - Pooja Go Admin</title>
</head>
@php
    $attention = app(\App\Services\Admin\Attention::class);
    $jobs = $attention->jobs();
    $waiting = array_sum(array_column($jobs, 'count'));
    $adminName = auth()->user()->name ?? 'Administrator';
    $websiteUrl = rtrim((string) config('store.frontend_url'), '/');
@endphp
<body class="bg-body-tertiary">
<a href="#content" class="visually-hidden-focusable position-absolute top-0 start-0 z-3 btn btn-primary m-2">Skip to the page</a>

<div class="d-lg-flex">
    @include('admin.layouts._sidebar')

    <div class="pg-main flex-grow-1 d-flex flex-column min-vh-100">
        <header class="pg-topbar sticky-top border-bottom">
            <div class="d-flex align-items-center gap-2 px-3 px-lg-4 py-2">
                <button class="btn btn-link link-body-emphasis d-lg-none px-1 fs-4 lh-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="Open menu"><i class="bi bi-list"></i></button>
                <span class="fw-semibold text-truncate d-lg-none">@yield('title', 'Admin')</span>

                <button type="button" class="btn d-none d-lg-flex align-items-center gap-2 bg-body-tertiary text-body-secondary border fw-normal text-start col-lg-6 col-xl-5" data-bs-toggle="modal" data-bs-target="#pgSearch">
                    <i class="bi bi-search"></i><span class="flex-grow-1 text-truncate">Search bookings, orders, customers...</span><kbd class="text-nowrap bg-body text-body-secondary border">Ctrl K</kbd>
                </button>

                <div class="ms-auto d-flex align-items-center gap-1 gap-sm-2">
                    <button type="button" class="btn btn-link link-body-emphasis d-lg-none px-2" data-bs-toggle="modal" data-bs-target="#pgSearch" aria-label="Search"><i class="bi bi-search"></i></button>
                    <a href="{{ $websiteUrl }}" class="btn btn-link link-body-emphasis px-2 d-none d-sm-inline-block" target="_blank" rel="noopener" aria-label="Open the website" data-bs-toggle="tooltip" data-bs-title="Open the website"><i class="bi bi-globe2"></i></a>
                    <button type="button" class="btn btn-link link-body-emphasis px-2" data-theme-toggle aria-label="Day or night view" data-bs-toggle="tooltip" data-bs-title="Day or night view"><i class="bi bi-moon-stars"></i></button>

                    <div class="dropdown">
                        <button type="button" class="btn btn-link link-body-emphasis px-2 position-relative" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="{{ $waiting ? $waiting . ' things waiting for you' : 'Nothing waiting' }}">
                            <i class="bi bi-bell"></i>
                            @if ($waiting)<span class="position-absolute top-0 start-50 badge rounded-pill text-bg-danger">{{ $waiting > 99 ? '99+' : $waiting }}</span>@endif
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow p-2">
                            <div class="px-2 pt-1 pb-2 fw-semibold">Waiting for you</div>
                            @forelse ($jobs as $job)
                                <a href="{{ $job['url'] }}" class="dropdown-item d-flex align-items-center gap-3 rounded-3 px-2">
                                    <span class="pg-icon bg-{{ $job['tone'] }}-subtle text-{{ $job['tone'] }}-emphasis"><i class="bi bi-{{ $job['icon'] }}"></i></span>
                                    <span class="fw-semibold">{{ $job['count'] }} {{ $job['text'] }}</span>
                                </a>
                            @empty
                                <p class="px-2 mb-2 text-body-secondary text-nowrap"><i class="bi bi-check-circle text-success me-2"></i>All done. Nothing is waiting.</p>
                            @endforelse
                        </div>
                    </div>

                    <div class="dropdown">
                        <button class="btn btn-link link-body-emphasis d-flex align-items-center gap-2 px-1 px-sm-2" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="My account">
                            <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary text-white fw-semibold small p-2 lh-1">{{ \Illuminate\Support\Str::of($adminName)->explode(' ')->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('') }}</span>
                            <span class="d-none d-xl-inline small">{{ $adminName }}</span>
                            <i class="bi bi-chevron-down small d-none d-sm-inline"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow p-2">
                            <li><span class="dropdown-item-text small text-body-secondary">Signed in as<br><span class="fw-semibold text-body">{{ $adminName }}</span></span></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item rounded-3" href="{{ route('admin.account.edit') }}"><i class="bi bi-person-gear me-2"></i>My account</a></li>
                            <li><a class="dropdown-item rounded-3" href="{{ $websiteUrl }}" target="_blank" rel="noopener"><i class="bi bi-globe2 me-2"></i>Open the website</a></li>
                            <li>
                                <form action="{{ route('admin.logout') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="dropdown-item rounded-3 text-danger"><i class="bi bi-box-arrow-right me-2"></i>Logout</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </header>

        <main id="content" class="flex-grow-1 p-3 p-lg-4">
            @foreach (['success' => 'check-circle-fill', 'error' => 'exclamation-triangle-fill'] as $kind => $icon)
                @if (session($kind))
                    @php $tone = $kind === 'error' ? 'danger' : 'success'; @endphp
                    <div class="alert alert-{{ $tone }} alert-dismissible fade show d-flex gap-2 shadow-sm" role="alert">
                        <i class="bi bi-{{ $icon }}"></i><div>{{ session($kind) }}</div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif
            @endforeach

            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show d-flex gap-2 shadow-sm" role="alert">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <div>
                        <strong>Please check these and save again:</strong>
                        <ul class="mb-0 mt-1 ps-3">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @yield('content')
        </main>

        <footer class="px-3 px-lg-4 py-3 small text-body-secondary d-flex flex-wrap justify-content-between gap-2">
            <span>&copy; {{ now()->year }} Pooja Go</span>
            <span>{{ now()->timezone('Asia/Kolkata')->format('l, d M Y') }}, India time</span>
        </footer>
    </div>
</div>

{{-- Search box --}}
<div class="modal fade" id="pgSearch" tabindex="-1" aria-label="Search the admin" aria-hidden="true" data-url="{{ route('admin.search') }}">
    <div class="modal-dialog modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="d-flex align-items-center gap-2 border-bottom px-3 py-2">
                <i class="bi bi-search text-body-secondary"></i>
                <input type="search" class="form-control form-control-lg border-0 shadow-none bg-transparent px-1" placeholder="Booking number, name, phone, email..." aria-label="Search the admin" autocomplete="off">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close search"></button>
            </div>
            <div class="pg-search-results overflow-y-auto p-2" data-search-list aria-live="polite"></div>
        </div>
    </div>
</div>

{{-- Question asked before something is removed or changed --}}
<div class="modal fade" id="pgConfirm" tabindex="-1" aria-label="Please confirm" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center p-4">
                <span class="pg-icon bg-warning-subtle text-warning-emphasis mb-3"><i class="bi bi-question-lg"></i></span>
                <p class="fw-semibold mb-4" data-confirm-text></p>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-danger" data-confirm-yes>Yes, continue</button>
                    <button type="button" class="btn btn-link link-body-emphasis" data-bs-dismiss="modal">No, go back</button>
                </div>
            </div>
        </div>
    </div>
</div>

@stack('scripts')
</body>
</html>
