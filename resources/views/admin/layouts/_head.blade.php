<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
{{-- Before the page is drawn, so the night view never flashes white --}}
<script>document.documentElement.dataset.bsTheme = localStorage.getItem('pgAdminTheme') === 'dark' ? 'dark' : 'light';</script>
@vite(['resources/scss/admin.scss', 'resources/js/admin.js'])
