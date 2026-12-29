{{-- One pooja of a priest. $index is a number, or __INDEX__ in the template that JavaScript copies. $service: the saved one, if any. --}}
@php
    $value = fn (string $key) => is_scalar($row[$key] ?? null) ? (string) $row[$key] : '';
    $error = fn (string $key) => $rowErrors?->first("services.{$index}.{$key}") ?: null;
    $isNew = $value('pooja') === 'new';
    $packages = array_values(array_filter((array) ($row['packages'] ?? []), 'is_array')) ?: [[]];
    $listed = $value('pooja') === '' || $isNew || $value('pooja') === 'keep' || collect($poojaChoices)->contains(fn ($names) => isset($names[$value('pooja')]));
@endphp
<div class="border rounded-3 p-3 bg-body-tertiary" data-pr-row>
    @if ($value('id'))<input type="hidden" name="services[{{ $index }}][id]" value="{{ $value('id') }}">@endif
    @if ($value('name'))<input type="hidden" name="services[{{ $index }}][name]" value="{{ $value('name') }}">@endif
    <div class="row g-3">
        <div class="col-12 col-md-8">
            <label for="service{{ $index }}Pooja" class="form-label">Pooja <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="service{{ $index }}Pooja" name="services[{{ $index }}][pooja]" @class(['form-select', 'is-invalid' => $error('pooja')]) data-pr-pooja required>
                <option value="">Choose a pooja</option>
                @if ($value('pooja') === 'keep' || ! $listed)
                    <option value="{{ $value('pooja') }}" selected>{{ $value('name') }}</option>
                @endif
                @foreach ($poojaChoices as $category => $names)
                    <optgroup label="{{ $category }}">
                        @foreach ($names as $id => $name)
                            <option value="{{ $id }}" @selected($value('pooja') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
                <option value="new" @selected($isNew)>The pooja is not in this list</option>
            </select>
            <div class="invalid-feedback">{{ $error('pooja') ?: 'Please choose a pooja from the list.' }}</div>
            <button type="button" class="btn btn-link btn-sm p-0 mt-1" data-pr-new-link data-pr-list-text="Choose from the list instead" data-pr-new-text="Pooja not listed? Add it">{{ $isNew ? 'Choose from the list instead' : 'Pooja not listed? Add it' }}</button>
        </div>
        <div class="col-12 col-md-4">
            <label for="service{{ $index }}Duration" class="form-label">Time needed <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="service{{ $index }}Duration" name="services[{{ $index }}][duration]" @class(['form-select', 'is-invalid' => $error('duration')]) required>
                <option value="">Choose</option>
                @foreach ($poojaDurations as $minutes => $label)
                    <option value="{{ $minutes }}" @selected($value('duration') === (string) $minutes)>{{ $label }}</option>
                @endforeach
            </select>
            <div class="invalid-feedback">{{ $error('duration') ?: 'Please choose how long it takes.' }}</div>
        </div>
        <div @class(['col-12', 'd-none' => ! $isNew]) data-pr-new>
            <label for="service{{ $index }}New" class="form-label">Name of the new pooja <span class="text-danger" aria-hidden="true">*</span></label>
            <input type="text" id="service{{ $index }}New" name="services[{{ $index }}][new_name]" value="{{ $value('new_name') }}" minlength="3" maxlength="150" @class(['form-control', 'is-invalid' => $error('new_name')]) placeholder="e.g. Ayusha Homam" autocomplete="off" required @disabled(! $isNew)>
            <div class="invalid-feedback">{{ $error('new_name') ?: 'Please enter the pooja name.' }}</div>
            <div class="alert alert-warning d-flex gap-2 rounded-3 small mt-3 mb-0" role="note">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i><span>A new pooja joins the list only after you approve it under Manage Poojas, where you can correct the name and add a photo. The packages below go live with it.</span>
            </div>
        </div>
    </div>

    @if ($service?->pooja && \App\Services\Admin\PoojaRequests::isRequest($service->pooja))
        <div class="alert alert-warning small mt-3 mb-0">{{ $service->pooja->status === 'pending' ? 'This pooja waits for your approval, so customers do not see it yet.' : 'This pooja was rejected, so customers do not see it.' }} <a href="{{ route('admin.poojas.edit', $service->pooja) }}" class="alert-link">Open the pooja</a></div>
    @elseif ($service?->pooja_id && ! $service->pooja?->is_active)
        <div class="alert alert-secondary small mt-3 mb-0">This pooja is switched off or archived under Manage Poojas, so customers do not see it.</div>
    @elseif ($service && ! $service->pooja_id)
        <div class="alert alert-info small mt-3 mb-0">This name was typed before the pooja list existed. Choose the right pooja from the list above, or <a href="{{ route('admin.priest-poojas.index') }}" class="alert-link">match all priest poojas at once</a>.</div>
    @endif

    <h3 class="h6 fw-bold mt-4 mb-2">Pricing Packages &amp; Tiers</h3>
    @if ($error('packages'))<div class="text-danger small mb-2">{{ $error('packages') }}</div>@endif
    <div class="d-grid gap-3" data-pr-packages>
        @foreach ($packages as $package)
            @include('admin.verifications.pujaris._pooja-package', ['number' => $loop->index])
        @endforeach
    </div>
    <div class="row g-3 align-items-end mt-0">
        <div class="col-12 col-md-8">
            <label for="service{{ $index }}Note" class="form-label">Note on the priest's page <span class="fw-normal text-body-secondary">(optional)</span></label>
            <input type="text" id="service{{ $index }}Note" name="services[{{ $index }}][description]" value="{{ $value('description') }}" maxlength="1000" @class(['form-control', 'is-invalid' => $error('description')])>
        </div>
        <div class="col-12 col-md-4">
            <div class="form-check form-switch mb-md-2">
                <input type="hidden" name="services[{{ $index }}][active]" value="0">
                <input type="checkbox" class="form-check-input" role="switch" id="service{{ $index }}Active" name="services[{{ $index }}][active]" value="1" @checked($value('active') !== '0')>
                <label class="form-check-label" for="service{{ $index }}Active">Show on the website</label>
            </div>
        </div>
    </div>
    <div class="d-flex flex-wrap justify-content-between gap-2 mt-3">
        <button type="button" class="btn btn-outline-primary btn-sm" data-pr-add-package><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add another package</button>
        <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none p-0 d-none" data-pr-remove>
            <i class="bi bi-trash me-1" aria-hidden="true"></i>Remove this pooja
        </button>
    </div>
</div>
