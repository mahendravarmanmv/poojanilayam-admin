@extends('admin.layouts.app')
@section('title', 'Review of ' . $review->itemName())

@section('content')
@php $customer = $review->customerProfile?->user; @endphp
<x-page-head :title="$review->itemName()" :text="$review->itemType() . ' review'" :back="route('admin.reviews.index')" back-text="Back to reviews">
    <x-slot:badge><x-status :value="$review->status" :tone="$review->status === 'hidden' ? 'secondary' : null" /></x-slot:badge>
</x-page-head>

<div class="row g-3">
    <div class="col-12 col-lg-8">
        <x-panel>
            <x-stars :rating="$review->rating" class="fs-4" />
            @if ($review->title)<h2 class="h4 mt-3 mb-0">{{ $review->title }}</h2>@endif
            <p class="fs-6 mt-3 text-break {{ $review->review_text ? '' : 'text-body-secondary' }}">{!! nl2br(e($review->review_text ?: 'No written feedback.')) !!}</p>
            {{-- Can be changed later, e.g. to hide a published review --}}
            <div class="d-flex flex-wrap gap-2 border-top pt-3 mt-4">
                @if ($review->status !== 'published')
                    <form method="POST" action="{{ route('admin.reviews.approve', $review) }}" data-confirm="Publish this review on the website?" data-confirm-yes="Publish" data-confirm-tone="success">@csrf @method('PATCH')<button type="submit" class="btn btn-success"><i class="bi bi-check-circle me-1"></i> Approve and publish</button></form>
                @endif
                @if (in_array($review->status, ['pending', 'published'], true))
                    <form method="POST" action="{{ route('admin.reviews.reject', $review) }}" data-confirm="{{ $review->status === 'published' ? 'Remove this review from the website?' : 'Reject this review?' }}" data-confirm-yes="{{ $review->status === 'published' ? 'Remove' : 'Reject' }}">@csrf @method('PATCH')<button type="submit" class="btn btn-outline-danger"><i class="bi bi-x-circle me-1"></i> {{ $review->status === 'published' ? 'Remove from website' : 'Reject' }}</button></form>
                @endif
            </div>
        </x-panel>
    </div>
    <div class="col-12 col-lg-4">
        <x-panel title="Details">
            <div class="row g-3">
                <x-detail class="col-12" label="Customer">@if ($customer)<a href="{{ route('admin.customers.show', $customer->id) }}">{{ $customer->name }}</a>@else Customer @endif</x-detail>
                <x-detail class="col-12" label="Email" :value="$customer?->email" />
                <x-detail class="col-12" label="Sent"><x-time :at="$review->submitted_at ?? $review->created_at" /></x-detail>
                <x-detail class="col-12" label="Published"><x-time :at="$review->published_at" none="Not published" /></x-detail>
                <x-detail class="col-12" label="Review number" :value="$review->review_id" />
            </div>
        </x-panel>
    </div>
</div>
@endsection
