@php
    $rows = old('options', $addon->exists
        ? $addon->options->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'description' => $o->description, 'price' => $o->price, 'is_active' => $o->is_active])->all()
        : [['id' => null, 'name' => '', 'description' => '', 'price' => '', 'is_active' => true]]);
    $rows = array_values($rows ?: [['id' => null, 'name' => '', 'description' => '', 'price' => '', 'is_active' => true]]);
@endphp

@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="row g-4">
    <div class="col-12 col-xl-4">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-body py-3"><h2 class="h6 fw-bold mb-0">Group</h2></div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="pooja_id" class="form-label">Pooja</label>
                    <select name="pooja_id" id="pooja_id" class="form-select @error('pooja_id') is-invalid @enderror" required>
                        <option value="">Choose a pooja</option>
                        @foreach ($poojas as $pooja)
                            <option value="{{ $pooja->id }}" @selected((string) old('pooja_id', $addon->pooja_id) === (string) $pooja->id)>{{ $pooja->name }}{{ $pooja->is_active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </select>
                    @error('pooja_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label for="name" class="form-label">Group name</label>
                    <input type="text" name="name" id="name" maxlength="150" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $addon->name) }}" required>
                    <div class="form-text">For your reference, e.g. Offerings or Prasadam.</div>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label for="description" class="form-label">Note <span class="text-muted">(optional)</span></label>
                    <textarea name="description" id="description" rows="2" maxlength="1000" class="form-control @error('description') is-invalid @enderror">{{ old('description', $addon->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row g-3 align-items-end">
                    <div class="col-6">
                        <label for="sort_order" class="form-label">Order</label>
                        <input type="number" name="sort_order" id="sort_order" min="0" max="9999" class="form-control @error('sort_order') is-invalid @enderror" value="{{ old('sort_order', $addon->sort_order ?? 0) }}">
                    </div>
                    <div class="col-6">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="is_active" value="1" @checked(old('is_active', $addon->is_active ?? true))>
                            <label class="form-check-label" for="is_active">Show on website</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header bg-body py-3 d-flex justify-content-between align-items-center gap-2">
                <h2 class="h6 fw-bold mb-0">Items devotees can add</h2>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addAddonItem"><i class="bi bi-plus-lg me-1"></i> Add item</button>
            </div>
            <div class="card-body">
                @error('options')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                <div id="addonItems" class="vstack gap-3">
                    @foreach ($rows as $i => $row)
                        @php $used = ! empty($row['id']) && in_array((int) $row['id'], $usedOptionIds ?? [], true); @endphp
                        <div class="border rounded-3 p-3 bg-light-subtle" data-addon-item>
                            <input type="hidden" name="options[{{ $i }}][id]" value="{{ $row['id'] ?? '' }}">
                            <div class="row g-2">
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1" for="opt_name_{{ $i }}">Item name</label>
                                    <input type="text" id="opt_name_{{ $i }}" name="options[{{ $i }}][name]" maxlength="150" class="form-control @error("options.$i.name") is-invalid @enderror" value="{{ $row['name'] ?? '' }}" placeholder="e.g. Annadanam for 10 people">
                                    @error("options.$i.name")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small mb-1" for="opt_price_{{ $i }}">Price (₹)</label>
                                    <input type="number" id="opt_price_{{ $i }}" name="options[{{ $i }}][price]" min="0" step="0.01" class="form-control @error("options.$i.price") is-invalid @enderror" value="{{ $row['price'] ?? '' }}" placeholder="0.00">
                                    @error("options.$i.price")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-6 col-md-3 d-flex align-items-end justify-content-between gap-2">
                                    <div class="form-check form-switch mb-2">
                                        <input type="hidden" name="options[{{ $i }}][is_active]" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="opt_active_{{ $i }}" name="options[{{ $i }}][is_active]" value="1" @checked($row['is_active'] ?? true)>
                                        <label class="form-check-label small" for="opt_active_{{ $i }}">Shown</label>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-danger mb-1" data-remove-item aria-label="Remove item" title="{{ $used ? 'Used in bookings: it will be hidden, not deleted' : 'Remove item' }}"><i class="bi bi-trash"></i></button>
                                </div>
                                <div class="col-12">
                                    <label class="form-label small mb-1" for="opt_desc_{{ $i }}">Short description <span class="text-muted">(optional)</span></label>
                                    <input type="text" id="opt_desc_{{ $i }}" name="options[{{ $i }}][description]" maxlength="500" class="form-control @error("options.$i.description") is-invalid @enderror" value="{{ $row['description'] ?? '' }}" placeholder="Shown under the item on the booking page">
                                </div>
                                @if ($used)
                                    <div class="col-12"><small class="text-muted"><i class="bi bi-info-circle me-1"></i>Already booked by devotees: removing it hides it instead of deleting it.</small></div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="small text-muted mb-0 mt-3">Devotees can pick any of the shown items and a quantity for each. Items appear in this order.</p>
            </div>
        </div>
    </div>
</div>

<div class="d-flex justify-content-end gap-2 mt-4">
    <a href="{{ route('admin.pooja-addons.index') }}" class="btn btn-outline-secondary">Cancel</a>
    <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i> {{ $submitLabel }}</button>
</div>

<template id="addonItemTemplate">
    <div class="border rounded-3 p-3 bg-light-subtle" data-addon-item>
        <input type="hidden" name="options[__i__][id]" value="">
        <div class="row g-2">
            <div class="col-12 col-md-6">
                <label class="form-label small mb-1" for="opt_name___i__">Item name</label>
                <input type="text" id="opt_name___i__" name="options[__i__][name]" maxlength="150" class="form-control" placeholder="e.g. Annadanam for 10 people">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1" for="opt_price___i__">Price (₹)</label>
                <input type="number" id="opt_price___i__" name="options[__i__][price]" min="0" step="0.01" class="form-control" placeholder="0.00">
            </div>
            <div class="col-6 col-md-3 d-flex align-items-end justify-content-between gap-2">
                <div class="form-check form-switch mb-2">
                    <input type="hidden" name="options[__i__][is_active]" value="0">
                    <input class="form-check-input" type="checkbox" role="switch" id="opt_active___i__" name="options[__i__][is_active]" value="1" checked>
                    <label class="form-check-label small" for="opt_active___i__">Shown</label>
                </div>
                <button type="button" class="btn btn-sm btn-outline-danger mb-1" data-remove-item aria-label="Remove item" title="Remove item"><i class="bi bi-trash"></i></button>
            </div>
            <div class="col-12">
                <label class="form-label small mb-1" for="opt_desc___i__">Short description <span class="text-muted">(optional)</span></label>
                <input type="text" id="opt_desc___i__" name="options[__i__][description]" maxlength="500" class="form-control" placeholder="Shown under the item on the booking page">
            </div>
        </div>
    </div>
</template>

@push('scripts')
<script>
(() => {
    const list = document.getElementById('addonItems');
    const template = document.getElementById('addonItemTemplate');
    if (!list || !template) return;
    let next = list.querySelectorAll('[data-addon-item]').length;

    document.getElementById('addAddonItem').addEventListener('click', () => {
        const html = template.innerHTML.replaceAll('__i__', String(next++));
        list.insertAdjacentHTML('beforeend', html);
        list.lastElementChild.querySelector('input[type="text"]').focus();
    });

    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-item]');
        if (!button) return;
        const items = list.querySelectorAll('[data-addon-item]');
        const item = button.closest('[data-addon-item]');
        if (items.length === 1) {
            item.querySelectorAll('input[type="text"], input[type="number"]').forEach((input) => { input.value = ''; });
            item.querySelector('input[type="hidden"]').value = '';
            return;
        }
        item.remove();
    });
})();
</script>
@endpush
