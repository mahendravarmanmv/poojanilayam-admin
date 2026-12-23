@extends('admin.layouts.app')
@section('title', 'Add Pooja Add-ons')

@section('content')
<div>
    <x-page-head title="Add pooja add-ons" text="Choose a pooja and list the extra sevas devotees can add while booking." :back="route('admin.pooja-addons.index')" back-text="Back to pooja add-ons" />
    <form method="POST" action="{{ route('admin.pooja-addons.store') }}" novalidate>
        @csrf
        @include('admin.pooja-addons._form', ['submitLabel' => 'Save Add-ons', 'usedOptionIds' => []])
    </form>
</div>
@endsection
