@extends('admin.layouts.app')
@section('title', 'Add Pooja Add-ons')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <a href="{{ route('admin.pooja-addons.index') }}" class="text-decoration-none small">&larr; Back to pooja add-ons</a>
        <h1 class="h3 fw-bold mt-2 mb-1">Add Pooja Add-ons</h1>
        <p class="text-muted mb-0">Choose a pooja and list the extra sevas devotees can add while booking it.</p>
    </div>
    <form method="POST" action="{{ route('admin.pooja-addons.store') }}" novalidate>
        @csrf
        @include('admin.pooja-addons._form', ['submitLabel' => 'Save Add-ons', 'usedOptionIds' => []])
    </form>
</div>
@endsection
