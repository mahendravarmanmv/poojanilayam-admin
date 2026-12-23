
@extends('admin.layouts.app')

@section('title', 'Edit Pooja Category')

@section('content')
<div>

    <x-page-head :title="$category->name" text="Pooja category" :back="route('admin.pooja-categories.index')" back-text="Back to pooja categories" />

    <div class="card border-0 shadow-sm rounded-4">

        <div class="card-header">
            <h2 class="h5 mb-0">Category Information</h2>
        </div>

        <div class="card-body">

            <form action="{{ route('admin.pooja-categories.update', $category) }}"
                  method="POST">
                @csrf
                @method('PUT')

                <div class="row g-3">

                    <div class="col-md-8">
                        <label class="form-label">
                            Category Name <span class="text-danger">*</span>
                        </label>

                        <input type="text"
                               name="name"
                               maxlength="150"
                               class="form-control @error('name') is-invalid @enderror"
                               value="{{ old('name', $category->name) }}"
                               required>

                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">
                            Description
                        </label>

                        <textarea name="description"
                                  rows="4"
                                  class="form-control @error('description') is-invalid @enderror">{{ old('description', $category->description) }}</textarea>

                        @error('description')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Category Code</label>
                        <input type="text"
                               class="form-control bg-body-tertiary"
                               value="{{ $category->category_code }}"
                               readonly>
                        <small class="text-body-secondary">
                            Category code cannot be changed.
                        </small>
                    </div>

                </div>

                <hr class="my-4">

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>
                        Update Category
                    </button>

                    <a href="{{ route('admin.pooja-categories.index') }}"
                       class="btn btn-light border">
                        Cancel
                    </a>
                </div>

            </form>

        </div>
    </div>

</div>
@endsection
