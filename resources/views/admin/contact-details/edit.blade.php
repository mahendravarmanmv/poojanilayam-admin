@extends('admin.layouts.app')
@section('title', 'Contact details')

@section('content')
<x-page-head title="Contact details" text="Shown on the website footer, contact page, policies and emails." />

<div class="row"><div class="col-12 col-xl-8">
    <x-panel>
        <form method="POST" action="{{ route('admin.contact-details.update') }}" class="row g-3">
            @csrf @method('PUT')
            <div class="col-12 col-md-6">
                <label class="form-label" for="phone">Phone</label>
                <input type="tel" name="phone" id="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $details['phone'] ?? '') }}" maxlength="30" placeholder="+91 98765 43210">
                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="email">Email</label>
                <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $details['email'] ?? '') }}" maxlength="191">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label class="form-label" for="hours">Working hours</label>
                <input type="text" name="hours" id="hours" class="form-control @error('hours') is-invalid @enderror" value="{{ old('hours', $details['hours'] ?? '') }}" maxlength="150" placeholder="Monday to Saturday, 9 AM to 7 PM">
            </div>
            <div class="col-12">
                <label class="form-label" for="address">Address</label>
                <textarea name="address" id="address" rows="3" class="form-control @error('address') is-invalid @enderror" maxlength="500">{{ old('address', $details['address'] ?? '') }}</textarea>
                <div class="form-text">Leave the working hours or address empty to hide them on the website.</div>
            </div>
            <div class="col-12"><button class="btn btn-primary">Save contact details</button></div>
        </form>
    </x-panel>
</div></div>
@endsection
