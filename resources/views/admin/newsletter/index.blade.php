@extends('admin.layouts.app')
@section('title', 'Newsletter')

@section('content')
<x-page-head title="Newsletter" text="Emails left in the newsletter box of the website.">
    <a href="{{ route('admin.newsletter.export') }}" class="btn btn-outline-primary"><i class="bi bi-download me-1"></i> Download Excel (CSV)</a>
</x-page-head>

<div class="card border-0 shadow-sm">
    <form method="GET" action="{{ route('admin.newsletter.index') }}" class="card-body d-flex flex-wrap gap-2">
        <div class="flex-grow-1"><input type="search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Search email" aria-label="Search email"></div>
        <button class="btn btn-primary"><i class="bi bi-search"></i> Search</button>
        @if (request('search'))<a class="btn btn-light" href="{{ route('admin.newsletter.index') }}">Clear</a>@endif
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Email</th><th>Joined</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($subscribers as $subscriber)
                    <tr>
                        <td class="fw-semibold text-break">{{ $subscriber->email }}</td>
                        <td class="text-body-secondary"><x-time :at="$subscriber->created_at" /></td>
                        <td class="text-end"><form method="POST" action="{{ route('admin.newsletter.destroy', $subscriber) }}" class="d-inline-block" data-confirm="Remove {{ $subscriber->email }} from the newsletter list? This cannot be undone." data-confirm-yes="Remove">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $subscriber->email }}"><i class="bi bi-trash me-1"></i> Remove</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="3"><x-empty icon="envelope-paper" title="No subscribers found">New sign-ups from the website appear here.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($subscribers->hasPages())<div class="card-footer">{{ $subscribers->links() }}</div>@endif
</div>
@endsection
