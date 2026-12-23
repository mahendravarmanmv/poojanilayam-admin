
@extends('admin.layouts.app')

@section('title', 'Edit Tax')

@section('content')

<x-page-head :title="$tax->name" text="Tax" :back="route('admin.taxes.index')" back-text="Back to taxes" />

<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body p-4">

        <form action="{{ route('admin.taxes.update', $tax->id) }}" method="POST">
            @csrf
            @method('PUT')

            @include('admin.taxes._form', [
                'buttonText' => 'Update Tax'
            ])

        </form>

    </div>
</div>

@endsection
