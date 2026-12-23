@extends('admin.layouts.app')

@section('title', 'Donation type')
@section('content')
<div>
    <x-page-head :title="$donationType->name" text="Donation type" :back="route('admin.donation-types.index')" back-text="Back to donation types" />
    <form method="POST" class="card card-body border-0 shadow-sm p-3 p-md-4" action="{{ route('admin.donation-types.update', $donationType) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')

    @include('admin.donation-types._form', [
        'submitLabel' => 'Save Changes'
    ])
</form>
</div>
@endsection
