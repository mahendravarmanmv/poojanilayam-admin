@extends('admin.layouts.app')
@section('title', 'Enquiry from ' . $enquiry->name)

@section('content')
<x-page-head :title="$enquiry->subject ?: 'Enquiry'" :back="route('admin.enquiries.index')" back-text="All enquiries">
    <x-slot:badge><x-status :value="$enquiry->status">{{ $statuses[$enquiry->status] ?? ucfirst($enquiry->status) }}</x-status></x-slot:badge>
</x-page-head>

<div class="row g-3">
    <div class="col-12 col-lg-7 col-xl-8 d-flex flex-column gap-3">
        <x-panel title="Message">
            <p class="fs-6 text-break mb-4">{!! nl2br(e($enquiry->message)) !!}</p>
            <div class="d-flex flex-wrap gap-2">
                @if ($enquiry->email)<a href="mailto:{{ $enquiry->email }}?subject={{ rawurlencode('Re: ' . ($enquiry->subject ?: 'Your message to Pooja Go')) }}" class="btn btn-primary"><i class="bi bi-reply me-1"></i> Reply by email</a>@endif
                @if ($enquiry->mobile)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $enquiry->mobile) }}" class="btn btn-outline-primary"><i class="bi bi-telephone me-1"></i> Call</a>@endif
            </div>
        </x-panel>
        <x-panel title="From">
            <div class="row g-3">
                <x-detail class="col-12 col-sm-6" label="Name" :value="$enquiry->name" />
                <x-detail class="col-12 col-sm-6" label="Phone" :value="$enquiry->mobile" />
                <x-detail class="col-12 col-sm-6" label="Email" :value="$enquiry->email" />
                <x-detail class="col-12 col-sm-6" label="Received"><x-time :at="$enquiry->created_at" /></x-detail>
                @if ($enquiry->responded_at)<x-detail class="col-12 col-sm-6" label="Answered"><x-time :at="$enquiry->responded_at" /> by {{ $enquiry->responder?->name ?? 'admin' }}</x-detail>@endif
            </div>
        </x-panel>
    </div>
    <div class="col-12 col-lg-5 col-xl-4">
        <x-panel title="Follow up">
            <form method="POST" action="{{ route('admin.enquiries.update', $enquiry) }}">
                @csrf @method('PUT')
                <label class="form-label" for="status">Status</label>
                <select name="status" id="status" class="form-select mb-3">@foreach ($statuses as $key => $label)<option value="{{ $key }}" @selected(old('status', $enquiry->status) === $key)>{{ $label }}</option>@endforeach</select>
                <label class="form-label" for="admin_notes">Private notes</label>
                <textarea name="admin_notes" id="admin_notes" rows="5" maxlength="5000" class="form-control mb-3" placeholder="Only admins see this">{{ old('admin_notes', $enquiry->admin_notes) }}</textarea>
                <button class="btn btn-primary w-100">Save</button>
            </form>
            <form method="POST" action="{{ route('admin.enquiries.destroy', $enquiry) }}" class="mt-2" data-confirm="Delete this enquiry from {{ $enquiry->name }}?" data-confirm-yes="Delete">@csrf @method('DELETE')<button class="btn btn-link link-danger w-100">Delete enquiry</button></form>
        </x-panel>
    </div>
</div>
@endsection
