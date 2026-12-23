@extends('admin.layouts.app')
@section('title', 'Taxes')

@section('content')
<x-page-head title="Taxes" text="Percentages added to bookings and orders.">
    <a href="{{ route('admin.taxes.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add tax</a>
</x-page-head>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Tax</th><th>Percentage</th><th>Added to</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($taxes as $tax)
                    <tr>
                        <td><div><a href="{{ route('admin.taxes.edit', $tax->id) }}" class="fw-semibold text-body">{{ $tax->name }}</a><div class="small text-body-secondary">{{ $tax->code }}{{ $tax->description ? ', ' . $tax->description : '' }}</div></div></td>
                        <td class="fw-semibold">{{ number_format((float) $tax->percentage, 2) }}%</td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                @forelse ($tax->modules as $module)
                                    <x-status :tone="$module->is_enabled ? 'success' : 'secondary'">{{ \Illuminate\Support\Str::headline($module->module) }}{{ $module->is_enabled ? '' : ' (off)' }}</x-status>
                                @empty
                                    <span class="small text-body-secondary">Not used anywhere</span>
                                @endforelse
                            </div>
                        </td>
                        <td><x-status :value="$tax->is_active ? 'active' : 'inactive'" /></td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.taxes.edit', $tax->id) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $tax->name }}"><i class="bi bi-pencil me-1"></i> Edit</a>
                                <form action="{{ route('admin.taxes.destroy', $tax->id) }}" method="POST" data-confirm="Delete the tax {{ $tax->name }}? New bookings and orders will no longer include it." data-confirm-yes="Delete">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $tax->name }}" title="Delete"><i class="bi bi-trash"></i></button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="percent" title="No taxes yet">Add a tax to include it in bookings and orders.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($taxes->hasPages())<div class="card-footer">{{ $taxes->links() }}</div>@endif
</div>
@endsection
