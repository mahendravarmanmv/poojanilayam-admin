@extends('admin.layouts.app')
@section('title', 'Enquiries')

@section('content')
<x-page-head title="Enquiries" text="Messages from the contact page of the website." />

<ul class="nav nav-pills gap-1 mb-3">
    @foreach (['' => 'All'] + $statuses as $key => $label)
        <li class="nav-item"><a class="nav-link {{ (string) request('status') === (string) $key ? 'active' : '' }}" href="{{ route('admin.enquiries.index', array_filter(['status' => $key, 'search' => request('search')])) }}">{{ $label }} <span class="badge rounded-pill {{ (string) request('status') === (string) $key ? 'text-bg-light' : 'bg-secondary-subtle text-secondary-emphasis' }} ms-1">{{ $key === '' ? $counts->sum() : ($counts[$key] ?? 0) }}</span></a></li>
    @endforeach
</ul>

<div class="card border-0 shadow-sm">
    <form method="GET" action="{{ route('admin.enquiries.index') }}" class="card-body d-flex flex-wrap gap-2">
        @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <div class="flex-grow-1"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Name, phone, email or words in the message" aria-label="Search enquiries"></div>
        <button class="btn btn-primary"><i class="bi bi-search"></i> Search</button>
        @if (request('search'))<a class="btn btn-light" href="{{ route('admin.enquiries.index', array_filter(['status' => request('status')])) }}">Clear</a>@endif
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>From</th><th>Message</th><th>Status</th><th>Received</th><th class="text-end">Details</th></tr></thead>
            <tbody>
                @forelse ($enquiries as $enquiry)
                    <tr>
                        <td><a href="{{ route('admin.enquiries.show', $enquiry) }}" class="text-body"><span class="d-block fw-semibold">{{ $enquiry->name }}</span><span class="small text-body-secondary text-break">{{ $enquiry->mobile ?: $enquiry->email }}</span></a></td>
                        <td><div><span class="fw-semibold">{{ $enquiry->subject ?: 'No subject' }}</span><div class="small text-body-secondary">{{ \Illuminate\Support\Str::limit($enquiry->message, 90) }}</div></div></td>
                        <td><x-status :value="$enquiry->status">{{ $statuses[$enquiry->status] ?? ucfirst($enquiry->status) }}</x-status></td>
                        <td class="small text-body-secondary"><x-time :at="$enquiry->created_at" /></td>
                        <td class="text-end"><a href="{{ route('admin.enquiries.show', $enquiry) }}" class="btn btn-sm btn-outline-primary" aria-label="Open the enquiry of {{ $enquiry->name }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="envelope-open" title="No enquiries here">Messages from the website contact page appear here.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($enquiries->hasPages())<div class="card-footer">{{ $enquiries->links() }}</div>@endif
</div>
@endsection
