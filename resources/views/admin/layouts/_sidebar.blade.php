@php
    $count = fn (string ...$names) => array_sum(array_map(fn ($name) => $attention->get($name), $names));

    // Items with 'children' open as a sub-menu. 'badge' = how many are waiting for the team.
    $menu = [
        '' => [
            ['Dashboard', 'grid-1x2', 'admin.dashboard', ['admin.dashboard']],
        ],
        'Daily work' => [
            ['Pooja', 'flower1', 'id' => 'menuPooja', 'children' => [
                ['Pooja Bookings', 'calendar-check', 'admin.bookings.index', ['admin.bookings.*'], $count('needs_priest', 'no_slot')],
                ['Manage Poojas', 'flower1', 'admin.poojas.index', ['admin.poojas.*', 'admin.priest-poojas.*'], $count('pooja_requests')],
                ['Pooja Availability', 'calendar2-week', 'admin.pooja-availability.index', ['admin.pooja-availability.*']],
                ['Pooja Add-ons', 'plus-circle', 'admin.pooja-addons.index', ['admin.pooja-addons.*']],
                ['Pooja Categories', 'folder2-open', 'admin.pooja-categories.index', ['admin.pooja-categories.*']],
                ['Pooja Deities', 'bank', 'admin.gods.index', ['admin.gods.*']],
            ]],
            ['Priests', 'person-badge', 'id' => 'menuPriests', 'children' => [
                ['Priest Bookings', 'person-check', 'admin.priest-bookings.index', ['admin.priest-bookings.*'], $count('priest_review')],
                ['Manage Priests', 'person-badge', 'admin.verifications.pujaris.index', ['admin.verifications.pujaris.*'], $count('priests')],
                ['Priests Page Content', 'layout-text-window', 'admin.priests-page.edit', ['admin.priests-page.*']],
            ]],
            ['Store', 'shop', 'id' => 'menuStore', 'children' => [
                ['Store Orders', 'box-seam', 'admin.orders.index', ['admin.orders.*'], $count('orders')],
                ['Manage Store', 'tags', 'admin.products.index', ['admin.products.*']],
                ['Store Categories', 'grid', 'admin.product-categories.index', ['admin.product-categories.*']],
                ['Store Settings', 'gear', 'admin.store-settings.edit', ['admin.store-settings.*']],
            ]],
            ['Astrology', 'stars', 'id' => 'menuAstrology', 'children' => [
                ['Daily Horoscopes', 'calendar3', 'admin.horoscopes.index', ['admin.horoscopes.*']],
                ['Zodiac Signs', 'moon-stars', 'admin.zodiac-signs.index', ['admin.zodiac-signs.*']],
                ['Consultations', 'chat-dots', 'admin.astrology.index', ['admin.astrology.*']],
                ['Astrology Page Content', 'layout-text-window', 'admin.astrology-page.edit', ['admin.astrology-page.*']],
            ]],
        ],
        'Money' => [
            ['Payments', 'credit-card', 'admin.payments.index', ['admin.payments.*']],
            ['Cancellations & Refunds', 'arrow-counterclockwise', 'admin.cancellations.index', ['admin.cancellations.*'], $count('refunds')],
            ['Donations', 'heart', 'id' => 'menuDonations', 'children' => [
                ['All Donations', 'heart', 'admin.donations.index', ['admin.donations.*']],
                ['Donation Types', 'gift', 'admin.donation-types.index', ['admin.donation-types.*']],
            ]],
            ['Tax Management', 'percent', 'admin.taxes.index', ['admin.taxes.*']],
        ],
        'People' => [
            ['Customers', 'people', 'admin.customers.index', ['admin.customers.*']],
            ['Enquiries', 'envelope', 'admin.enquiries.index', ['admin.enquiries.*'], $count('enquiries')],
            ['Support Tickets', 'headset', 'admin.support.index', ['admin.support.*'], $count('tickets')],
            ['Reviews & Ratings', 'star-half', 'admin.reviews.index', ['admin.reviews.*'], $count('reviews')],
            ['Newsletter', 'envelope-paper', 'admin.newsletter.index', ['admin.newsletter.*']],
        ],
        'Settings' => [
            ['Contact Details', 'telephone', 'admin.contact-details.edit', ['admin.contact-details.*']],
            ['Google Meet', 'camera-video', 'admin.google-meet.show', ['admin.google-meet.*']],
        ],
    ];
    $link = 'nav-link d-flex align-items-center gap-3 rounded-3 px-3';
@endphp
<aside id="adminSidebar" class="pg-sidebar offcanvas-lg offcanvas-start sticky-lg-top vh-100 border-0" tabindex="-1" aria-labelledby="adminSidebarLabel">
    <div class="d-flex flex-column h-100 w-100">
        <div class="d-flex align-items-center justify-content-between px-3 pt-3 pb-2">
            <a href="{{ route('admin.dashboard') }}" id="adminSidebarLabel" aria-label="Pooja Go admin, dashboard">
                <img src="{{ asset('images/logo.webp') }}" width="156" height="52" alt="Pooja Go">
            </a>
            <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#adminSidebar" aria-label="Close menu"></button>
        </div>

        <nav class="flex-grow-1 overflow-y-auto px-2 pb-4" aria-label="Admin menu">
            @foreach ($menu as $section => $items)
                @if ($section)
                    <div class="small fw-semibold text-gold px-3 pt-3 pb-1">{{ $section }}</div>
                @endif
                <ul class="nav flex-column gap-1">
                    @foreach ($items as $item)
                        @if (isset($item['children']))
                            @php
                                $open = request()->routeIs(...collect($item['children'])->pluck(3)->flatten()->all());
                                $waiting = collect($item['children'])->sum(fn ($child) => $child[4] ?? 0);
                            @endphp
                            <li class="nav-item">
                                <button type="button" class="{{ $link }} w-100 border-0 bg-transparent text-start" data-bs-toggle="collapse" data-bs-target="#{{ $item['id'] }}" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="{{ $item['id'] }}">
                                    <i class="bi bi-{{ $item[1] }}"></i>
                                    <span class="flex-grow-1">{{ $item[0] }}</span>
                                    @if ($waiting)<span class="badge rounded-pill text-bg-gold" title="Waiting for you">{{ $waiting }}</span>@endif
                                    <i class="bi bi-chevron-down pg-chevron small"></i>
                                </button>
                                <div class="collapse {{ $open ? 'show' : '' }}" id="{{ $item['id'] }}">
                                    <ul class="nav flex-column gap-1 ms-4 ps-1 my-1 border-start border-white border-opacity-10">
                                        @foreach ($item['children'] as $child)
                                            @php $active = request()->routeIs(...$child[3]); @endphp
                                            <li class="nav-item">
                                                <a href="{{ route($child[2]) }}" class="{{ $link }} small py-2 {{ $active ? 'active' : '' }}" data-title="{{ $child[0] }}" data-section="{{ $item[0] }}" data-icon="{{ $child[1] }}" @if ($active) aria-current="page" @endif>
                                                    <span class="flex-grow-1">{{ $child[0] }}</span>
                                                    @if (! empty($child[4]))<span class="badge rounded-pill text-bg-gold" title="Waiting for you">{{ $child[4] }}</span>@endif
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </li>
                        @else
                            @php $active = request()->routeIs(...$item[3]); @endphp
                            <li class="nav-item">
                                <a href="{{ route($item[2]) }}" class="{{ $link }} {{ $active ? 'active' : '' }}" data-title="{{ $item[0] }}" data-section="{{ $section }}" data-icon="{{ $item[1] }}" @if ($active) aria-current="page" @endif>
                                    <i class="bi bi-{{ $item[1] }}"></i>
                                    <span class="flex-grow-1">{{ $item[0] }}</span>
                                    @if (! empty($item[4]))<span class="badge rounded-pill text-bg-gold" title="Waiting for you">{{ $item[4] }}</span>@endif
                                </a>
                            </li>
                        @endif
                    @endforeach
                </ul>
            @endforeach
        </nav>
    </div>
</aside>
