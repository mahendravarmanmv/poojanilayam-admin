@extends('admin.layouts.app')

@section('title', 'Edit ' . $sign->english_name)

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <a href="{{ route('admin.zodiac-signs.index') }}" class="text-decoration-none small">&larr; Back to zodiac signs</a>
        <h1 class="h3 mt-2 mb-1"><span class="me-2">{{ $sign->glyph() }}</span>Edit {{ $sign->english_name }}</h1>
        <p class="text-muted mb-0">The website link for this sign stays <code>/astrology/horoscope?sign={{ $sign->slug }}</code>.</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('admin.zodiac-signs.update', $sign) }}" class="card card-body shadow-sm border-0" style="max-width: 900px">
        @csrf
        @method('PUT')
        <div class="row g-3">
            @foreach ([
                'english_name' => ['English name', true, 100, 'Aries'],
                'name' => ['Vedic name (rashi)', true, 100, 'Mesha'],
                'symbol' => ['Symbol', true, 16, '♈'],
                'date_range' => ['Dates', false, 60, 'Mar 21 – Apr 19'],
                'element' => ['Element', false, 30, 'Fire'],
                'ruling_planet' => ['Ruling planet', false, 60, 'Mars (Mangal)'],
            ] as $field => [$label, $required, $max, $placeholder])
                <div class="col-12 col-md-6">
                    <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                    <input type="text" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $max }}" placeholder="{{ $placeholder }}"
                           class="form-control @error($field) is-invalid @enderror" value="{{ old($field, $sign->{$field}) }}" @required($required)>
                    @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <div class="col-12">
                <label for="description" class="form-label">About this sign <span class="text-muted small">(optional, shown on the sign's reading page)</span></label>
                <textarea id="description" name="description" rows="4" class="form-control @error('description') is-invalid @enderror">{{ old('description', $sign->description) }}</textarea>
                @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-6 col-md-3">
                <label for="status" class="form-label">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="active" @selected(old('status', $sign->status) === 'active')>Shown</option>
                    <option value="inactive" @selected(old('status', $sign->status) === 'inactive')>Hidden</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label for="sort_order" class="form-label">Display order</label>
                <input type="number" id="sort_order" name="sort_order" min="0" class="form-control @error('sort_order') is-invalid @enderror" value="{{ old('sort_order', $sign->sort_order) }}" required>
                @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <a href="{{ route('admin.zodiac-signs.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection
