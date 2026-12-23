@extends('admin.layouts.app')
@section('title', 'Temples Directory')

@section('content')
<x-page-head title="Temples" />

<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Temple Name</th>
                    <th>Location</th>
                    <th>Verification</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($temples as $t)
                <tr>
                    <td class="fw-bold">{{ $t->name }}</td>
                    <td>{{ $t->city->name ?? 'City' }}, {{ $t->state->name ?? 'State' }}</td>
                    <td>
                        <span class="badge {{ $t->is_verified ? 'bg-success' : 'bg-warning' }} rounded-pill">
                            {{ $t->is_verified ? 'Verified Temple' : 'Pending Verification' }}
                        </span>
                    </td>
                    <td class="text-end">
                        <a href="{{ route('admin.temples.show', $t) }}" class="btn btn-sm btn-outline-primary">Manage <i class="bi bi-arrow-right"></i></a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center py-4 text-body-secondary">No temples registered.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($temples->hasPages())<div class="card-footer">{{ $temples->links() }}</div>@endif
</div>
@endsection