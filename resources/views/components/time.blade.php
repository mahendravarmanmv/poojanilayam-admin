{{-- A moment saved in UTC, shown in India time. --}}
@props(['at' => null, 'format' => 'd M Y, h:i A', 'none' => '-'])
<span {{ $attributes }}>{{ $at ? \Illuminate\Support\Carbon::parse($at, 'UTC')->timezone('Asia/Kolkata')->format($format) : $none }}</span>