@extends('admin.layouts.app')
@section('title', 'Store Settings')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Store Settings</h1>
        <p class="text-muted mb-0">Delivery charges, payment options, stock rules and delivery pincodes for the public Store.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-tags me-1"></i>Products</a>
        <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-seam me-1"></i>Orders</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-6">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body p-4">
                <h5 class="fw-semibold mb-3">General</h5>
                <form method="POST" action="{{ route('admin.store-settings.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        @foreach ($fields as $key => [$label, $type, $default, $help])
                            @php($name = str_replace('.', '_', $key))
                            @if ($type === 'boolean')
                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="{{ $name }}" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="{{ $name }}" name="{{ $name }}" value="1" @checked(old($name, filter_var($values[$key], FILTER_VALIDATE_BOOLEAN)))>
                                        <label class="form-check-label fw-semibold" for="{{ $name }}">{{ $label }}</label>
                                        @if ($help)<div class="form-text mt-0">{{ $help }}</div>@endif
                                    </div>
                                    @error($name)<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                            @else
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold" for="{{ $name }}">{{ $label }}</label>
                                    <input type="number" class="form-control @error($name) is-invalid @enderror" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $values[$key]) }}" min="0" step="{{ $type === 'decimal' ? '0.01' : '1' }}" required>
                                    @if ($help)<div class="form-text">{{ $help }}</div>@endif
                                    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            @endif
                        @endforeach
                    </div>
                    <div class="alert alert-light border small mt-4 mb-0">
                        Product tax comes from <a href="{{ route('admin.taxes.index') }}">Tax Management</a>: any active tax assigned to the <strong>Products</strong> module is added on top of product prices at checkout.
                    </div>
                    <button type="submit" class="btn btn-primary mt-4"><i class="bi bi-save me-1"></i>Save settings</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-6">
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-4">
                <h5 class="fw-semibold mb-1">Delivery pincodes</h5>
                <p class="text-muted small">Add pincodes you deliver to, with an optional delivery charge or delivery time for that area. Paste many at once, one per line or separated by commas.</p>
                <form method="POST" action="{{ route('admin.store-settings.pincodes.store') }}">
                    @csrf
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-semibold" for="pincodes">Pincodes</label>
                            <textarea id="pincodes" name="pincodes" rows="3" class="form-control @error('pincodes') is-invalid @enderror" placeholder="500001, 500002&#10;560001" required>{{ old('pincodes') }}</textarea>
                            @error('pincodes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6"><label class="form-label small fw-semibold" for="pinCity">City</label><input id="pinCity" name="city" class="form-control" value="{{ old('city') }}" maxlength="150"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold" for="pinState">State</label><input id="pinState" name="state" class="form-control" value="{{ old('state') }}" maxlength="150"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold" for="pinFee">Delivery charge (₹)</label><input id="pinFee" name="shipping_fee" type="number" step="0.01" min="0" class="form-control" value="{{ old('shipping_fee') }}" placeholder="Store default"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold" for="pinMin">Days from</label><input id="pinMin" name="delivery_days_min" type="number" min="0" class="form-control" value="{{ old('delivery_days_min') }}" placeholder="Default"></div>
                        <div class="col-md-4"><label class="form-label small fw-semibold" for="pinMax">Days to</label><input id="pinMax" name="delivery_days_max" type="number" min="0" class="form-control @error('delivery_days_max') is-invalid @enderror" value="{{ old('delivery_days_max') }}" placeholder="Default">@error('delivery_days_max')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input type="hidden" name="cod_available" value="0">
                                <input class="form-check-input" type="checkbox" id="pinCod" name="cod_available" value="1" @checked(old('cod_available', true))>
                                <label class="form-check-label" for="pinCod">Cash on Delivery available here</label>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm mt-3"><i class="bi bi-plus-lg me-1"></i>Save pincodes</button>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-0">
                <form method="GET" class="p-3 border-bottom d-flex gap-2">
                    <input type="search" name="pincode" class="form-control form-control-sm" placeholder="Find pincode" value="{{ request('pincode') }}" inputmode="numeric" aria-label="Find pincode">
                    <button class="btn btn-sm btn-outline-secondary">Search</button>
                </form>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th class="ps-3">Pincode</th><th>Area</th><th>Charge</th><th>Days</th><th>COD</th><th>Delivers</th><th class="text-end pe-3"></th></tr></thead>
                        <tbody>
                            @forelse ($pincodes as $pin)
                                <tr>
                                    <td class="ps-3 fw-semibold">{{ $pin->pincode }}</td>
                                    <td class="small">{{ collect([$pin->city, $pin->state])->filter()->implode(', ') ?: '—' }}</td>
                                    <td class="small">{{ $pin->shipping_fee !== null ? '₹' . number_format((float) $pin->shipping_fee, 2) : 'Default' }}</td>
                                    <td class="small">{{ $pin->delivery_days_min !== null ? $pin->delivery_days_min . '–' . ($pin->delivery_days_max ?? $pin->delivery_days_min) : 'Default' }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.store-settings.pincodes.update', $pin) }}">@csrf @method('PATCH')
                                            <input type="hidden" name="is_active" value="{{ $pin->is_active ? 1 : 0 }}"><input type="hidden" name="cod_available" value="{{ $pin->cod_available ? 0 : 1 }}">
                                            <button class="btn btn-sm badge {{ $pin->cod_available ? 'bg-success' : 'bg-secondary' }} border-0" title="Toggle COD">{{ $pin->cod_available ? 'Yes' : 'No' }}</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.store-settings.pincodes.update', $pin) }}">@csrf @method('PATCH')
                                            <input type="hidden" name="is_active" value="{{ $pin->is_active ? 0 : 1 }}"><input type="hidden" name="cod_available" value="{{ $pin->cod_available ? 1 : 0 }}">
                                            <button class="btn btn-sm badge {{ $pin->is_active ? 'bg-success' : 'bg-danger' }} border-0" title="Toggle delivery">{{ $pin->is_active ? 'Yes' : 'Blocked' }}</button>
                                        </form>
                                    </td>
                                    <td class="text-end pe-3">
                                        <form method="POST" action="{{ route('admin.store-settings.pincodes.destroy', $pin) }}" onsubmit="return confirm('Remove {{ $pin->pincode }} from the list?');">@csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $pin->pincode }}"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4 small">No pincodes listed. With “Deliver only to listed pincodes” off, all valid Indian pincodes are accepted.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($pincodes->hasPages())<div class="p-3">{{ $pincodes->links() }}</div>@endif
            </div>
        </div>
    </div>
</div>
@endsection
