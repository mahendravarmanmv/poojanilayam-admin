@extends('admin.layouts.app')

@section('title', 'Add New Priest')

@section('content')
<div>
    <x-page-head title="Add priest" text="The profile appears on the website once it is approved." :back="route('admin.verifications.pujaris.index')" back-text="Back to priests" />

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <form action="{{ route('admin.verifications.pujaris.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Legal Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" maxlength="150" class="form-control" value="{{ old('name') }}" required placeholder="e.g. Ramesh Sharma">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Public Display Name <span class="text-danger">*</span></label>
                        <input type="text" name="display_name" maxlength="150" class="form-control" value="{{ old('display_name') }}" required placeholder="e.g. Pt. Ramesh Sharma">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Email Address <span class="text-danger">*</span></label>
                        <input type="email" name="email" maxlength="191" class="form-control" value="{{ old('email') }}" required placeholder="priest@example.com">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="phone" maxlength="20" class="form-control" value="{{ old('phone') }}" placeholder="+91 9876543210">
                    </div>
					
					<div class="col-md-6">
					<label for="location" class="form-label">
					Location
					</label>
					<input type="text"  name="location" id="location" class="form-control" value="{{ old('location') }}" maxlength="255" placeholder="e.g. Hyderabad, Telangana">
					</div>

                    <div class="col-md-6">
                        <label class="form-label">Years of Experience <span class="text-danger">*</span></label>
                        <input type="number" name="experience_years" class="form-control" value="{{ old('experience_years', 5) }}" min="0" max="70" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Primary Specialization</label>
                        <input type="text" name="specialization" maxlength="150" class="form-control" value="{{ old('specialization') }}" placeholder="e.g. Vedic rituals, Griha Pravesh">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Verification Status <span class="text-danger">*</span></label>
                        <select name="verification_status" class="form-select" required>
                            <option value="approved" {{ old('verification_status', 'approved') === 'approved' ? 'selected' : '' }}>Approved (Visible on Website)</option>
                            <option value="pending" {{ old('verification_status') === 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="rejected" {{ old('verification_status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Profile Photo</label>
                        <input type="file" name="profile_photo" class="form-control" accept="image/jpeg,image/png,image/webp">
                        <small class="text-body-secondary">JPG, PNG or WebP, up to 2 MB.</small>
                    </div>

					<div class="col-12">
					<label class="form-label">Languages Known</label>
					<div class="d-flex flex-wrap gap-3">
					@forelse ($languages as $lang)
					<div class="form-check">
					<input class="form-check-input" type="checkbox" name="languages[]" value="{{ $lang->id }}" id="lang_{{ $lang->id }}" {{ in_array($lang->id, old('languages', [])) ? 'checked' : '' }}>
					<label class="form-check-label" for="lang_{{ $lang->id }}">{{ $lang->name }}</label>
					</div>
					@empty
					<span class="text-body-secondary small">No languages configured. Run the language seed query in phpMyAdmin.</span>
					@endforelse
					</div>
					</div>

                    <div class="col-12">
                        <label class="form-label">Bio / Profile Description</label>
                        <textarea name="bio" rows="4" class="form-control" placeholder="Short description or background of the priest...">{{ old('bio') }}</textarea>
                    </div>

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', true) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="is_active">Active & Available in Directory</label>
                        </div>
                    </div>
                </div>

                @include('admin.verifications.pujaris._poojas')

                <div class="mt-4 pt-3 border-top">
                    <button type="submit" class="btn btn-primary px-4">Create Priest</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection