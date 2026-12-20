@extends('admin.layouts.app')
@section('title', 'Bulk Import Store Products')
@section('content')
<div class="d-flex justify-content-between align-items-start align-items-sm-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Bulk import products</h1>
        <p class="text-muted mb-0">Add many store products at once from an Excel sheet.</p>
    </div>
    <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Back to Products</a>
</div>

@if($result)
    @php($importedCount = count($result['imported']))
    <section class="card border-0 shadow-sm rounded-4 mb-4" aria-labelledby="importResultTitle">
        <div class="card-body p-3 p-md-4">
            <h2 id="importResultTitle" class="h5 fw-bold mb-3">Result for <span class="text-break">{{ $result['file'] }}</span></h2>

            @if($importedCount && ! $result['error_count'])
                <div class="alert alert-success mb-3"><i class="bi bi-check-circle-fill me-2"></i><strong>{{ $importedCount }} {{ \Illuminate\Support\Str::plural('product', $importedCount) }} imported.</strong> Every row was saved.</div>
            @elseif($importedCount)
                <div class="alert alert-warning mb-3"><i class="bi bi-exclamation-circle-fill me-2"></i><strong>{{ $importedCount }} imported, {{ $result['error_count'] }} {{ \Illuminate\Support\Str::plural('row', $result['error_count']) }} skipped.</strong> Fix the rows listed below and upload only those rows again.</div>
            @else
                <div class="alert alert-danger mb-3"><i class="bi bi-x-circle-fill me-2"></i><strong>Nothing was imported.</strong>
                    {{ $result['error_count'] }} {{ \Illuminate\Support\Str::plural('row', $result['error_count']) }} {{ $result['error_count'] === 1 ? 'needs' : 'need' }} fixing.
                    @if($result['not_imported_valid']) The other {{ $result['not_imported_valid'] }} {{ \Illuminate\Support\Str::plural('row', $result['not_imported_valid']) }} {{ $result['not_imported_valid'] === 1 ? 'is' : 'are' }} fine and will be saved once you fix the sheet and upload it again, or tick “Import the valid rows” to save them now.@endif
                </div>
            @endif

            @if($result['skipped_examples'])
                <p class="small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>{{ $result['skipped_examples'] }} example {{ \Illuminate\Support\Str::plural('row', $result['skipped_examples']) }} (SKU starting with EXAMPLE-) skipped.</p>
            @endif
            @if(! empty($result['unused_images']))
                <p class="small text-muted mb-2"><i class="bi bi-image me-1"></i>These uploaded images were not named in any imported row: <span class="text-break">{{ implode(', ', $result['unused_images']) }}</span></p>
            @endif

            @if($result['error_count'])
                <h3 class="h6 fw-bold mt-3 mb-2 text-danger">Rows to fix</h3>
                <ul class="list-group mb-3">
                    @foreach($result['errors'] as $error)
                        <li class="list-group-item">
                            <div class="d-flex flex-wrap align-items-baseline gap-2 mb-1">
                                <span class="badge text-bg-danger">Row {{ $error['row'] }}</span>
                                @if($error['name'] !== '')<span class="fw-semibold text-break">{{ $error['name'] }}</span>@endif
                                @if($error['sku'] !== '')<code class="small">{{ $error['sku'] }}</code>@endif
                            </div>
                            <ul class="small mb-0 ps-3">
                                @foreach($error['messages'] as $message)<li>{{ $message }}</li>@endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
                @if($result['error_count'] > count($result['errors']))
                    <p class="small text-muted">Showing the first {{ count($result['errors']) }} of {{ $result['error_count'] }} rows with problems.</p>
                @endif
            @endif

            @if($importedCount)
                <h3 class="h6 fw-bold mt-3 mb-2 text-success">Imported products</h3>
                <div class="table-responsive border rounded-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th scope="col">Row</th><th scope="col">Product</th><th scope="col">SKU</th><th scope="col">Images</th><th scope="col">Store</th><th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach($result['imported'] as $item)
                                <tr>
                                    <td>{{ $item['row'] }}</td>
                                    <td class="fw-semibold">{{ $item['name'] }}</td>
                                    <td><code>{{ $item['sku'] }}</code></td>
                                    <td>{{ $item['images'] }}</td>
                                    <td><span class="badge {{ $item['active'] ? 'bg-success' : 'bg-secondary' }}">{{ $item['active'] ? 'Active' : 'Hidden' }}</span></td>
                                    <td class="text-end"><a href="{{ route('admin.products.edit', $item['id']) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Edit {{ $item['name'] }}"><i class="bi bi-pencil"></i> Edit</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endif

<div class="row g-4">
    <div class="col-lg-5">
        <section class="card border-0 shadow-sm rounded-4 h-100" aria-labelledby="stepOneTitle">
            <div class="card-body p-3 p-md-4">
                <h2 id="stepOneTitle" class="h5 fw-bold mb-2"><span class="badge rounded-pill text-bg-primary me-2">1</span>Download the sample sheet</h2>
                <p class="text-muted small">The sheet has every product column, an example row, dropdowns for category and product type, and an Instructions tab.</p>
                <a href="{{ route('admin.products.import.template') }}" class="btn btn-outline-primary w-100 mb-3"><i class="bi bi-file-earmark-spreadsheet me-1"></i> Download sample Excel</a>
                <ul class="small text-muted ps-3 mb-0">
                    <li>One product per row. Columns marked <strong>*</strong> are required: name, sku, category, price, stock_quantity.</li>
                    <li><strong>Category:</strong> use a category name from the dropdown, or its ID.
                        @if($categories->isEmpty())<span class="text-danger d-block">No active categories yet. <a href="{{ route('admin.product-categories.create') }}">Create one first</a>.</span>@endif
                    </li>
                    <li><strong>Images:</strong> type the image file names in <code>image_files</code> (comma separated) and choose the same files below when you upload. The first image becomes the main image.</li>
                    <li>The grey example row (SKU starting with <code>EXAMPLE-</code>) is always skipped.</li>
                    <li>Up to {{ $maxRows }} products per file.</li>
                </ul>
            </div>
        </section>
    </div>
    <div class="col-lg-7">
        <section class="card border-0 shadow-sm rounded-4 h-100" aria-labelledby="stepTwoTitle">
            <div class="card-body p-3 p-md-4">
                <h2 id="stepTwoTitle" class="h5 fw-bold mb-3"><span class="badge rounded-pill text-bg-primary me-2">2</span>Upload the filled sheet</h2>
                <form action="{{ route('admin.products.import.store') }}" method="POST" enctype="multipart/form-data" id="productImportForm">
                    @csrf
                    <div class="mb-3">
                        <label for="importFile" class="form-label fw-semibold">Excel sheet <span class="text-danger">*</span></label>
                        <input type="file" id="importFile" name="file" class="form-control @error('file') is-invalid @enderror" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" required aria-describedby="importFileHelp">
                        @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div id="importFileHelp" class="form-text">Excel workbook (.xlsx) or CSV, up to 5 MB.</div>
                    </div>
                    <div class="mb-3">
                        <label for="importImages" class="form-label fw-semibold">Product images <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="file" id="importImages" name="images[]" multiple class="form-control @error('images') is-invalid @enderror @error('images.*') is-invalid @enderror" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" aria-describedby="importImagesHelp">
                        @error('images')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @error('images.*')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div id="importImagesHelp" class="form-text">JPG, PNG or WebP, 5 MB each, up to {{ $maxImageFiles }} files. File names must match the <code>image_files</code> column. Images are resized and saved as WebP automatically.</div>
                    </div>
                    <div class="form-check mb-3">
                        <input type="hidden" name="skip_invalid" value="0">
                        <input class="form-check-input" type="checkbox" id="skipInvalid" name="skip_invalid" value="1" @checked(old('skip_invalid'))>
                        <label class="form-check-label" for="skipInvalid">Import the valid rows even if some rows have problems</label>
                        <div class="form-text">Leave this off to save nothing until every row is correct.</div>
                    </div>
                    <div class="d-grid d-sm-block">
                    <button type="submit" class="btn btn-primary px-4" id="importSubmit" @disabled($categories->isEmpty())>
                        <span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true" id="importSpinner"></span>
                        <i class="bi bi-upload me-1" id="importIcon"></i> <span id="importLabel">Check and import</span>
                    </button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>

<section class="card border-0 shadow-sm rounded-4 mt-4" aria-labelledby="columnGuideTitle">
    <div class="card-body p-3 p-md-4">
        <h2 id="columnGuideTitle" class="h6 fw-bold mb-3">Column guide</h2>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th scope="col">Column</th><th scope="col">Required</th><th scope="col">What to enter</th></tr></thead>
                <tbody>
                    @foreach($columns as $key => $column)
                        <tr>
                            <td><code class="text-nowrap">{{ $key }}</code></td>
                            <td>@if($column[0])<span class="badge text-bg-danger">Required</span>@else<span class="text-muted small">Optional</span>@endif</td>
                            <td class="small">{{ $column[1] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
    document.getElementById('productImportForm')?.addEventListener('submit', function (event) {
        const button = document.getElementById('importSubmit');
        if (button.disabled) { event.preventDefault(); return; }
        button.disabled = true;
        document.getElementById('importSpinner').classList.remove('d-none');
        document.getElementById('importIcon').classList.add('d-none');
        document.getElementById('importLabel').textContent = 'Checking rows…';
    });
    // Coming back with the browser Back button shows the form ready again.
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        document.getElementById('importSubmit').disabled = false;
        document.getElementById('importSpinner').classList.add('d-none');
        document.getElementById('importIcon').classList.remove('d-none');
        document.getElementById('importLabel').textContent = 'Check and import';
    });
</script>
@endpush
