@extends('admin.layouts.app')
@section('title', 'Support tickets')

@section('content')
<x-page-head title="Support tickets" text="Problems customers reported from their website account." />

@if ($needsOptions)
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-3">
        <span><strong>Customers cannot raise tickets yet.</strong> The website form has no issue types or priorities to choose from.</span>
        <form method="POST" action="{{ route('admin.support.options') }}">@csrf<button class="btn btn-warning">Add the usual ones</button></form>
    </div>
@endif

<ul class="nav nav-pills gap-1 mb-3">
    @foreach (['' => 'All'] + $statuses as $key => $label)
        <li class="nav-item"><a class="nav-link {{ (string) request('status') === (string) $key ? 'active' : '' }}" href="{{ route('admin.support.index', array_filter(['status' => $key, 'search' => request('search')])) }}">{{ $label }} <span class="badge rounded-pill {{ (string) request('status') === (string) $key ? 'text-bg-light' : 'bg-secondary-subtle text-secondary-emphasis' }} ms-1">{{ $key === '' ? $counts->sum() : ($counts[$key] ?? 0) }}</span></a></li>
    @endforeach
</ul>

<div class="card border-0 shadow-sm">
    <form method="GET" action="{{ route('admin.support.index') }}" class="card-body d-flex flex-wrap gap-2">
        @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <div class="flex-grow-1"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Ticket number, subject or customer" aria-label="Search tickets"></div>
        <button class="btn btn-primary"><i class="bi bi-search"></i> Search</button>
        @if (request('search'))<a class="btn btn-light" href="{{ route('admin.support.index', array_filter(['status' => request('status')])) }}">Clear</a>@endif
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Ticket</th><th>Customer</th><th>Type</th><th>Priority</th><th>Status</th><th>Last message</th><th class="text-end">Details</th></tr></thead>
            <tbody>
                @forelse ($tickets as $ticket)
                    <tr>
                        <td><a href="{{ route('admin.support.show', $ticket) }}" class="text-body"><span class="d-block fw-semibold">{{ $ticket->subject }}</span><span class="small text-body-secondary">{{ $ticket->ticket_id }}</span></a></td>
                        <td>{{ $ticket->customerProfile?->user?->name ?? 'Customer' }}</td>
                        <td>{{ $ticket->category->name }}</td>
                        <td>{{ $ticket->priority->name }}</td>
                        <td><x-status :value="$ticket->status" :tone="$ticket->status === 'open' ? 'warning' : ($ticket->status === 'closed' ? 'secondary' : null)">{{ $statuses[$ticket->status] ?? ucfirst($ticket->status) }}</x-status></td>
                        <td class="small text-body-secondary"><x-time :at="$ticket->last_message_at ?? $ticket->created_at" /></td>
                        <td class="text-end"><a href="{{ route('admin.support.show', $ticket) }}" class="btn btn-sm btn-outline-primary" aria-label="Open ticket {{ $ticket->ticket_id }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="headset" title="No tickets here">Tickets customers raise on the website appear here.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($tickets->hasPages())<div class="card-footer">{{ $tickets->links() }}</div>@endif
</div>
@endsection
