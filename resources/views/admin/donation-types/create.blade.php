@extends('admin.layouts.app')

@section('title', 'Donation type')
@section('content')
<div>
    <x-page-head title="Add donation type" text="A purpose that visitors can choose when donating." :back="route('admin.donation-types.index')" back-text="Back to donation types" />
    <form method="POST" class="card card-body border-0 shadow-sm p-3 p-md-4" action="{{ route('admin.donation-types.store') }}" enctype="multipart/form-data">
    @csrf

    @include('admin.donation-types._form', [
        'submitLabel' => 'Create Donation Type'
    ])
</form>
</div>
@endsection
