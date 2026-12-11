{{-- Tabs shared by the three Astrology content screens --}}
<ul class="nav nav-pills gap-2 mb-4">
    <li class="nav-item">
        <a href="{{ route('admin.horoscopes.index') }}" class="nav-link {{ request()->routeIs('admin.horoscopes.*') ? 'active' : 'bg-white border' }}">
            <i class="bi bi-calendar3 me-1"></i> Daily Horoscopes
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('admin.zodiac-signs.index') }}" class="nav-link {{ request()->routeIs('admin.zodiac-signs.*') ? 'active' : 'bg-white border' }}">
            <i class="bi bi-stars me-1"></i> Zodiac Signs
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('admin.astrology-page.edit') }}" class="nav-link {{ request()->routeIs('admin.astrology-page.*') ? 'active' : 'bg-white border' }}">
            <i class="bi bi-layout-text-window me-1"></i> Page Content
        </a>
    </li>
    <li class="nav-item ms-md-auto">
        <a href="{{ rtrim((string) config('store.frontend_url'), '/') }}/astrology" target="_blank" rel="noopener" class="nav-link bg-white border">
            <i class="bi bi-box-arrow-up-right me-1"></i> View on Website
        </a>
    </li>
</ul>
