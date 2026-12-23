@extends('admin.layouts.app')
@section('title', 'Reviews & Ratings')

@section('content')
<x-page-head title="Reviews and ratings" text="Reviews show on the website only after you approve them." />

<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.reviews.index')" :fields="['q', 'status']">
        <div class="col-12 col-xl"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Priest, pooja, customer, review number or words" aria-label="Search reviews"></div>
        <div class="col-12 col-xl-3"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All reviews</option>@foreach (['pending' => 'Waiting for approval', 'published' => 'Published', 'rejected' => 'Rejected', 'hidden' => 'Hidden'] as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Reviewed</th><th>Rating</th><th>Review</th><th>Customer</th><th>Status</th><th>Sent</th><th class="text-end">Details</th></tr></thead>
            <tbody>
                @forelse ($reviews as $review)
                    @php $customer = $review->customerProfile?->user; @endphp
                    <tr>
                        <td><a href="{{ route('admin.reviews.show', $review) }}" class="fw-semibold text-body">{{ $review->itemName() }}<span class="d-block small fw-normal text-body-secondary">{{ $review->itemType() }}</span></a></td>
                        <td><x-stars :rating="$review->rating" /></td>
                        <td><div>@if ($review->title)<span class="fw-semibold">{{ $review->title }}</span>@endif<div class="small text-body-secondary">{{ \Illuminate\Support\Str::limit($review->review_text, 90) ?: 'No written feedback' }}</div></div></td>
                        <td><div>{{ $customer?->name ?? 'Customer' }}<div class="small text-body-secondary text-break">{{ $customer?->email }}</div></div></td>
                        <td><x-status :value="$review->status" :tone="$review->status === 'hidden' ? 'secondary' : null" /></td>
                        <td class="small text-body-secondary"><x-time :at="$review->submitted_at ?? $review->created_at" /></td>
                        <td class="text-end"><a href="{{ route('admin.reviews.show', $review) }}" class="btn btn-sm btn-outline-primary" aria-label="Open review {{ $review->review_id }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="star" title="No reviews found">{{ request()->filled('q') || request()->filled('status') ? 'Try clearing the search or status filter.' : 'Reviews appear here when customers send them.' }}</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($reviews->hasPages())<div class="card-footer">{{ $reviews->links() }}</div>@endif
</div>
@endsection
