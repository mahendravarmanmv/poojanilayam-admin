{{-- One price package of a pooja row. $index and $number are numbers, or __INDEX__ and __PACKAGE__ in the templates. --}}
@php
    $packageValue = fn (string $key) => is_scalar($package[$key] ?? null) ? (string) $package[$key] : '';
    $packageError = fn (string $key) => $rowErrors?->first("services.{$index}.packages.{$number}.{$key}") ?: null;
    $packageName = "services[{$index}][packages][{$number}]";
    $packageId = "service{$index}Package{$number}";
    $packageType = $packageValue('type') ?: 'standard';
    $decimal = str_contains($packageValue('price') . $packageValue('discount'), '.') ? '0.01' : '1';
@endphp
<div class="border rounded-3 p-3 bg-body" data-pr-package>
    <div class="row g-3 align-items-end">
        <div class="col-12 col-md-4">
            <label for="{{ $packageId }}Type" class="form-label">Package type <span class="text-danger" aria-hidden="true">*</span></label>
            <select id="{{ $packageId }}Type" name="{{ $packageName }}[type]" @class(['form-select', 'is-invalid' => $packageError('type')]) data-pr-type required>
                @foreach (\App\Models\PujariServicePackage::TYPES as $type => $label)
                    <option value="{{ $type }}" @selected($packageType === $type)>{{ $label }}</option>
                @endforeach
            </select>
            <div class="invalid-feedback">{{ $packageError('type') ?: 'Please choose the package type.' }}</div>
        </div>
        <div class="col-6 col-md-4">
            <label for="{{ $packageId }}Price" class="form-label">Price (₹) <span class="text-danger" aria-hidden="true">*</span></label>
            <input type="number" id="{{ $packageId }}Price" name="{{ $packageName }}[price]" value="{{ $packageValue('price') }}" min="1" max="999999" step="{{ $decimal }}" inputmode="numeric" @class(['form-control', 'is-invalid' => $packageError('price')]) placeholder="e.g. 3100" data-pr-price required>
            <div class="invalid-feedback">{{ $packageError('price') ?: 'Please enter the price in rupees.' }}</div>
        </div>
        <div class="col-6 col-md-4">
            <label for="{{ $packageId }}Discount" class="form-label">Discount price (₹)</label>
            <input type="number" id="{{ $packageId }}Discount" name="{{ $packageName }}[discount]" value="{{ $packageValue('discount') }}" min="1" max="999999" step="{{ $decimal }}" inputmode="numeric" @class(['form-control', 'is-invalid' => $packageError('discount')]) placeholder="Optional" data-pr-discount>
            <div class="invalid-feedback">{{ $packageError('discount') ?: 'The discount price must be lower than the price.' }}</div>
        </div>
        <div @class(['col-12', 'd-none' => $packageType !== 'custom']) data-pr-custom>
            <label for="{{ $packageId }}Title" class="form-label">Your package name <span class="text-danger" aria-hidden="true">*</span></label>
            <input type="text" id="{{ $packageId }}Title" name="{{ $packageName }}[title]" value="{{ $packageValue('title') }}" minlength="2" maxlength="60" @class(['form-control', 'is-invalid' => $packageError('title')]) placeholder="e.g. Traditional Package" autocomplete="off" required @disabled($packageType !== 'custom')>
            <div class="invalid-feedback">{{ $packageError('title') ?: 'Please enter a name for this package.' }}</div>
        </div>
        <div class="col-12">
            <label for="{{ $packageId }}Description" class="form-label">Description <span class="fw-normal text-body-secondary">(optional)</span></label>
            <input type="text" id="{{ $packageId }}Description" name="{{ $packageName }}[description]" value="{{ $packageValue('description') }}" maxlength="500" @class(['form-control', 'is-invalid' => $packageError('description')]) placeholder="What this package includes" autocomplete="off">
            <div class="invalid-feedback">{{ $packageError('description') ?: 'Please use up to 500 letters, without links.' }}</div>
        </div>
    </div>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
        <div class="form-check mb-0">
            <input type="checkbox" class="form-check-input" id="{{ $packageId }}Samagri" name="{{ $packageName }}[samagri]" value="1" @checked($packageValue('samagri') === '1')>
            <label class="form-check-label" for="{{ $packageId }}Samagri">Includes samagri</label>
        </div>
        <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none p-0 d-none" data-pr-remove-package><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Remove package</button>
    </div>
</div>
