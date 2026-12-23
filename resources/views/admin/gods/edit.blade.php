
@extends('admin.layouts.app')

@section('title', 'Edit Pooja Deity')

@section('content')
<div>

    <x-page-head :title="$god->name" text="Deity" :back="route('admin.gods.index')" back-text="Back to deities" />

    <div class="card border-0 shadow-sm rounded-4">

        <div class="card-header">
            <h2 class="h5 mb-0">Deity Information</h2>
        </div>

        <div class="card-body">

            <form action="{{ route('admin.gods.update', $god) }}" method="POST">
                @csrf
                @method('PUT')

                <div class="row g-3">

                    <div class="col-md-8">
                        <label class="form-label">
                            Deity Name <span class="text-danger">*</span>
                        </label>

                        <input type="text"
                               name="name"
                               maxlength="150"
                               class="form-control @error('name') is-invalid @enderror"
                               value="{{ old('name', $god->name) }}"
                               required>

                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Short Description</label>

                        <textarea name="short_description"
                                  rows="2"
                                  maxlength="500"
                                  class="form-control @error('short_description') is-invalid @enderror">{{ old('short_description', $god->short_description) }}</textarea>

                        @error('short_description')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Description</label>

                        <textarea name="description"
                                  rows="4"
                                  class="form-control @error('description') is-invalid @enderror">{{ old('description', $god->description) }}</textarea>

                        @error('description')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Sort Order</label>

                        <input type="number"
                               name="sort_order"
                               min="0"
                               class="form-control @error('sort_order') is-invalid @enderror"
                               value="{{ old('sort_order', $god->sort_order) }}">

                        @error('sort_order')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label d-block">Featured</label>

                        <input type="hidden" name="is_featured" value="0">

                        <div class="form-check form-switch mt-2">
                            <input type="checkbox"
                                   name="is_featured"
                                   value="1"
                                   class="form-check-input"
                                   id="is_featured"
                                   {{ old('is_featured', $god->is_featured) ? 'checked' : '' }}>

                            <label class="form-check-label" for="is_featured">
                                Mark as featured
                            </label>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label d-block">Status</label>

                        <input type="hidden" name="is_active" value="0">

                        <div class="form-check form-switch mt-2">
                            <input type="checkbox"
                                   name="is_active"
                                   value="1"
                                   class="form-check-input"
                                   id="is_active"
                                   {{ old('is_active', $god->is_active) ? 'checked' : '' }}>

                            <label class="form-check-label" for="is_active">
                                Active
                            </label>
                        </div>

                        @error('is_active')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Deity Code</label>

                        <input type="text"
                               class="form-control bg-body-tertiary"
                               value="{{ $god->god_code }}"
                               readonly>

                        <small class="text-body-secondary">
                            Deity code cannot be changed.
                        </small>
                    </div>

                </div>

                <hr class="my-4">

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>
                        Update Deity
                    </button>

                    <a href="{{ route('admin.gods.index') }}"
                       class="btn btn-light border">
                        Cancel
                    </a>
                </div>

            </form>

        </div>
    </div>

</div>
@endsection
