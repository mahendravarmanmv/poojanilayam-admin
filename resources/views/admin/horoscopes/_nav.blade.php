{{-- Tabs shared by the three Astrology content screens --}}
<ul class="nav nav-pills gap-1 mb-3">
    <li class="nav-item">
        <a href="{{ route('admin.horoscopes.index') }}" class="nav-link {{ request()->routeIs('admin.horoscopes.*') ? 'active' : '' }}">
            <i class="bi bi-calendar3 me-1"></i> Daily Horoscopes
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('admin.zodiac-signs.index') }}" class="nav-link {{ request()->routeIs('admin.zodiac-signs.*') ? 'active' : '' }}">
            <i class="bi bi-stars me-1"></i> Zodiac Signs
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('admin.astrology-page.edit') }}" class="nav-link {{ request()->routeIs('admin.astrology-page.*') ? 'active' : '' }}">
            <i class="bi bi-layout-text-window me-1"></i> Page Content
        </a>
    </li>
</ul>
