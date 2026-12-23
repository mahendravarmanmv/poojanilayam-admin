@extends('admin.layouts.app')
@section('title', 'Add Store Product')
@section('content')
<x-page-head title="Add product" :back="route('admin.products.index')" back-text="Back to products" />
@if($categories->isEmpty())
    <div class="alert alert-warning">There are no active product categories yet. Create or activate a category before adding a product.</div>
@endif
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <form action="{{ route('admin.products.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @include('admin.products._form')
        <div class="d-flex gap-2 mt-4"><button type="submit" class="btn btn-primary" @disabled($categories->isEmpty())><i class="bi bi-save me-1"></i> Save Product</button><a href="{{ route('admin.products.index') }}" class="btn btn-light">Cancel</a></div>
    </form>
</div></div>
@endsection
