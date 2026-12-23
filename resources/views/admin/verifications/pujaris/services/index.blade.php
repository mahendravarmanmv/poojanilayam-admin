@extends('admin.layouts.app')
@section('title', 'Priest services')

@section('content')
<x-page-head :title="'Services of ' . ($pujari->display_name ?: ($pujari->user?->name ?? 'Priest #' . $pujari->id))" text="Devotees book the priest for these poojas, at these prices." :back="route('admin.verifications.pujaris.show', $pujari->id)" back-text="Back to the priest">
    <a href="{{ route('admin.verifications.pujaris.services.create', $pujari->id) }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add service</a>
</x-page-head>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Service</th><th>Price</th><th>Time</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($services as $service)
                    <tr>
                        <td><div><span class="fw-semibold">{{ $service->service_name }}</span>@if ($service->description)<div class="small text-body-secondary">{{ $service->description }}</div>@endif</div></td>
                        <td class="fw-semibold">₹{{ number_format((float) $service->price, 2) }}</td>
                        <td class="text-nowrap">{{ $service->duration_minutes ? $service->duration_minutes . ' min' : '-' }}</td>
                        <td><x-status :value="$service->is_active ? 'active' : 'inactive'" /></td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.verifications.pujaris.services.edit', [$pujari->id, $service->id]) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $service->service_name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                <form action="{{ route('admin.verifications.pujaris.services.toggle-status', [$pujari->id, $service->id]) }}" method="POST">@csrf @method('PATCH')<button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap">{{ $service->is_active ? 'Turn off' : 'Turn on' }}</button></form>
                                <form action="{{ route('admin.verifications.pujaris.services.destroy', [$pujari->id, $service->id]) }}" method="POST" data-confirm="Delete the service {{ $service->service_name }}?" data-confirm-yes="Delete">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $service->service_name }}" title="Delete"><i class="bi bi-trash"></i></button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="list-check" title="No services yet">Devotees can book this priest only after you add at least one.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($services->hasPages())<div class="card-footer">{{ $services->links() }}</div>@endif
</div>
@endsection
