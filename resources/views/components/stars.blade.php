@props(['rating' => 0])
<span {{ $attributes->class('text-warning text-nowrap') }} role="img" aria-label="{{ $rating }} out of 5 stars">@for ($star = 1; $star <= 5; $star++)<i class="bi bi-star{{ $star <= (int) $rating ? '-fill' : '' }}"></i>@endfor</span>
