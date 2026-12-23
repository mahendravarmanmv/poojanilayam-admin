@extends('admin.layouts.app')
@section('title', 'Edit Product Category')
@section('content')
<x-page-head :title="$category->name" text="Product category" :back="route('admin.product-categories.index')" back-text="Back to product categories" />
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><form method="POST" action="{{ route('admin.product-categories.update', $category) }}">@csrf @method('PUT') @include('admin.product-categories._form')<div class="mt-4"><button class="btn btn-primary" type="submit">Update Category</button></div></form></div></div>
@endsection
