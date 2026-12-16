@extends('admin.layouts.app')
@section('title', 'Edit Pooja Add-ons')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <a href="{{ route('admin.pooja-addons.index', ['pooja_id' => $addon->pooja_id]) }}" class="text-decoration-none small">&larr; Back to pooja add-ons</a>
        <h1 class="h3 fw-bold mt-2 mb-1">Edit Add-ons: {{ $addon->name }}</h1>
        <p class="text-muted mb-0">Changes show on the website booking page straight away. Bookings already made keep the price they were paid at.</p>
    </div>
    <form method="POST" action="{{ route('admin.pooja-addons.update', $addon) }}" novalidate>
        @csrf
        @method('PUT')
        @include('admin.pooja-addons._form', ['submitLabel' => 'Update Add-ons'])
    </form>
</div>
@endsection
