@extends('admin.layouts.app')
@section('title', 'Donation types')

@section('content')
@php $site = rtrim((string) config('store.frontend_url'), '/'); @endphp
<x-page-head title="Donation types" text="Active types appear on the website's Donations page, in this order.">
    <a href="{{ $site }}/donations" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1"></i> View on Website</a>
    <a href="{{ route('admin.donation-types.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add donation type</a>
</x-page-head>
<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.donation-types.index')" :fields="['q', 'status']">
        <div class="col-12 col-sm-8 col-xl"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name or code" aria-label="Search name or code"></div>
        <div class="col-12 col-sm-4 col-xl-3"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option></select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Donation type</th><th>Code</th><th>Order</th><th>Donations</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($donationTypes as $type)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <x-thumb :src="$type->image_path ? $site . '/' . ltrim($type->image_path, '/') : null" :alt="$type->name" icon="heart" />
                                <div>
                                    <a href="{{ route('admin.donation-types.edit', $type) }}" class="fw-semibold text-body">{{ $type->name }}</a>
                                    @if ($type->description)<div class="small text-body-secondary">{{ \Illuminate\Support\Str::limit($type->description, 90) }}</div>@endif
                                </div>
                            </div>
                        </td>
                        <td class="small text-body-secondary">{{ $type->type_code }}</td>
                        <td>{{ $type->sort_order }}</td>
                        <td>{{ $type->donations_count }}</td>
                        <td><x-status :value="$type->status" /></td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.donation-types.edit', $type) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $type->name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                @if ($type->donations_count + $type->campaigns_count > 0)
                                    <span title="It has donations, so it cannot be deleted. Make it inactive instead."><button type="button" class="btn btn-sm btn-outline-danger" disabled aria-label="{{ $type->name }} has donations and cannot be deleted"><i class="bi bi-trash"></i></button></span>
                                @else
                                    <form method="POST" action="{{ route('admin.donation-types.destroy', $type) }}" data-confirm="Delete the donation type {{ $type->name }}?" data-confirm-yes="Delete">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $type->name }}" title="Delete"><i class="bi bi-trash"></i></button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="heart" title="No donation types found">Add one so visitors can choose it when donating.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($donationTypes->hasPages())<div class="card-footer">{{ $donationTypes->links() }}</div>@endif
</div>
@endsection
