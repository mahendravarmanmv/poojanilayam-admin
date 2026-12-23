@extends('admin.layouts.app')
@section('title', 'Add Product Category')
@section('content')
<x-page-head title="Add product category" :back="route('admin.product-categories.index')" back-text="Back to product categories" />
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><form method="POST" action="{{ route('admin.product-categories.store') }}">@csrf @include('admin.product-categories._form')<div class="mt-4"><button class="btn btn-primary" type="submit">Save Category</button></div></form></div></div>
@endsection
