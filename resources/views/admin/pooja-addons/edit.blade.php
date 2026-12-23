@extends('admin.layouts.app')
@section('title', 'Edit Pooja Add-ons')

@section('content')
<div>
    <x-page-head :title="$addon->name" text="Changes show on the website booking page straight away." :back="route('admin.pooja-addons.index', ['pooja_id' => $addon->pooja_id])" back-text="Back to pooja add-ons" />
    <form method="POST" action="{{ route('admin.pooja-addons.update', $addon) }}" novalidate>
        @csrf
        @method('PUT')
        @include('admin.pooja-addons._form', ['submitLabel' => 'Update Add-ons'])
    </form>
</div>
@endsection
