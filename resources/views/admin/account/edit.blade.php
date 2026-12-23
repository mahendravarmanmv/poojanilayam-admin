@extends('admin.layouts.app')
@section('title', 'My account')

@section('content')
<x-page-head title="My account" text="Your own name and password for this admin panel." />

<div class="row g-3">
    <div class="col-12 col-lg-6">
        <x-panel title="Your details">
            <form method="POST" action="{{ route('admin.account.update') }}">
                @csrf @method('PUT')
                <label class="form-label" for="name">Name</label>
                <input type="text" name="name" id="name" class="form-control mb-3 @error('name') is-invalid @enderror" value="{{ old('name', $user->name) }}" maxlength="150" required autocomplete="name">
                <div class="row g-3 mb-4">
                    <x-detail class="col-12 col-sm-6" label="Sign-in email" :value="$user->email" />
                    <x-detail class="col-12 col-sm-6" label="Role" :value="$user->roles->pluck('name')->implode(', ')" />
                </div>
                <button class="btn btn-primary">Save name</button>
            </form>
        </x-panel>
    </div>
    <div class="col-12 col-lg-6">
        <x-panel title="Change password">
            <form method="POST" action="{{ route('admin.account.password') }}">
                @csrf @method('PUT')
                @foreach (['current_password' => ['Current password', 'current-password', null], 'password' => ['New password', 'new-password', 'At least 10 characters, with letters and numbers.'], 'password_confirmation' => ['New password again', 'new-password', null]] as $field => [$label, $auto, $help])
                    <div class="mb-3">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        <div class="input-group">
                            <input type="password" name="{{ $field }}" id="{{ $field }}" class="form-control @error($field) is-invalid @enderror" autocomplete="{{ $auto }}" required>
                            <button type="button" class="btn btn-outline-secondary" data-show-password="#{{ $field }}" aria-label="Show {{ strtolower($label) }}" aria-pressed="false"><i class="bi bi-eye"></i></button>
                        </div>
                        @if ($help)<div class="form-text">{{ $help }}</div>@endif
                    </div>
                @endforeach
                <button class="btn btn-primary">Change password</button>
            </form>
        </x-panel>
    </div>
</div>
@endsection
