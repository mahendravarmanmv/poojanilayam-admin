
@extends('admin.layouts.app')

@section('title', 'Add Tax')

@section('content')

<x-page-head title="Add tax" text="Choose the percentage and where it applies." :back="route('admin.taxes.index')" back-text="Back to taxes" />

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">

        <form action="{{ route('admin.taxes.store') }}" method="POST">
            @csrf

            @include('admin.taxes._form', [
                'buttonText' => 'Save Tax'
            ])

        </form>

    </div>
</div>

@endsection
