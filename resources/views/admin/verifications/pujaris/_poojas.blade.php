{{-- The poojas this priest performs, chosen from the central list, each with the priest's own packages. Script: resources/js/pooja-rows.js --}}
@php
    $services = isset($pujari) ? $pujari->services->keyBy('id') : collect();
    $rows = array_values(array_filter((array) old('services', $errors->any() ? [] : $poojaRows), 'is_array'));
@endphp
<section class="border-top pt-4 mt-4" id="poojas">
    <h2 class="h5 mb-1"><i class="bi bi-flower1 text-primary me-2"></i>Poojas and prices</h2>
    <p class="small text-body-secondary">Choose from the pooja list and set this priest's own packages. Customers see and pay these prices.</p>
    <input type="hidden" name="poojas_shown" value="1">
    @foreach ($services as $service)<input type="hidden" name="shown_services[]" value="{{ $service->id }}">@endforeach
    <div data-pr-list data-pr-min="0" data-pr-max="50" data-pr-max-packages="{{ \App\Services\Priests\PriestPoojas::MAX_PACKAGES }}">
        <div class="d-grid gap-3" data-pr-rows>
            @foreach ($rows as $row)
                @include('admin.verifications.pujaris._pooja-row', ['index' => $loop->index, 'rowErrors' => $errors, 'service' => $services->get((int) ($row['id'] ?? 0))])
            @endforeach
        </div>
        <template data-pr-row-template>
            @include('admin.verifications.pujaris._pooja-row', ['index' => '__INDEX__', 'row' => [], 'rowErrors' => null, 'service' => null])
        </template>
        <template data-pr-package-template>
            @include('admin.verifications.pujaris._pooja-package', ['index' => '__INDEX__', 'number' => '__PACKAGE__', 'package' => [], 'rowErrors' => null])
        </template>
        <button type="button" class="btn btn-outline-primary mt-3 d-none" data-pr-add><i class="bi bi-plus-lg me-1"></i> Add a pooja</button>
    </div>
</section>
