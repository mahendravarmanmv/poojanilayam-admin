
@extends('admin.layouts.app')

@section('title', 'Create Pooja Category')

@section('content')
<div>

    <x-page-head title="Add pooja category" text="Groups poojas on the website." :back="route('admin.pooja-categories.index')" back-text="Back to pooja categories" />

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header">
            <h2 class="h5 mb-0">Category Information</h2>
        </div>

        <div class="card-body">

            <form action="{{ route('admin.pooja-categories.store') }}"
                  method="POST">
                @csrf

                <div class="row g-3">

                    <div class="col-md-8">
                        <label class="form-label">
                            Category Name <span class="text-danger">*</span>
                        </label>

                        <input type="text"
                               name="name"
                               maxlength="150"
                               class="form-control @error('name') is-invalid @enderror"
                               value="{{ old('name') }}"
                               placeholder="e.g., Ganesh Pooja"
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
                                  class="form-control @error('description') is-invalid @enderror"
                                  placeholder="Enter category description...">{{ old('description') }}</textarea>

                        @error('description')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                </div>

                <hr class="my-4">

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>
                        Create Category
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
