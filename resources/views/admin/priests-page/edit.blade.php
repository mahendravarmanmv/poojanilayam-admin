@extends('admin.layouts.app')

@section('title', 'Priests Page Content')

@section('content')
@php $frontend = rtrim((string) config('store.frontend_url'), '/'); @endphp
<div class="container-fluid py-3">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">Priests Page</h1>
            <p class="text-muted mb-0">
                Texts and banner image of the website's Priests page. The priest cards come from
                <a href="{{ route('admin.verifications.pujaris.index') }}">Manage Priests</a>: only active, approved priests are listed.
            </p>
        </div>
        <a href="{{ $frontend }}/priests" target="_blank" rel="noopener" class="btn btn-outline-secondary flex-shrink-0">
            <i class="bi bi-box-arrow-up-right me-1"></i> View on Website
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('admin.priests-page.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="row g-4">
            @foreach ($sections as $group => $names)
                <div class="col-12 col-xl-6">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header bg-white fw-semibold">{{ $group }}</div>
                        <div class="card-body">
                            @foreach ($names as $name)
                                @php
                                    $key = 'priests_page.' . $name;
                                    [$label, $type, $default, $max, $help, $required] = $fields[$key];
                                @endphp
                                <div class="mb-3">
                                    <label for="{{ $name }}" class="form-label">
                                        {{ $label }} @unless ($required)<span class="text-muted small">(optional)</span>@endunless
                                    </label>
                                    @if ($type === 'textarea')
                                        <textarea id="{{ $name }}" name="{{ $name }}" rows="3" maxlength="{{ $max }}" class="form-control @error($name) is-invalid @enderror" @required($required)>{{ old($name, $values[$key]) }}</textarea>
                                    @else
                                        <input type="text" id="{{ $name }}" name="{{ $name }}" maxlength="{{ $max }}" class="form-control @error($name) is-invalid @enderror" value="{{ old($name, $values[$key]) }}" @required($required)>
                                    @endif
                                    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if ($help)<div class="form-text">{{ $help }}</div>@endif
                                </div>
                            @endforeach

                            @if ($group === 'Top banner')
                                <div class="mb-1">
                                    <label for="hero_image" class="form-label">Banner image <span class="text-muted small">(optional)</span></label>
                                    <div class="d-flex align-items-start gap-3">
                                        <img src="{{ $frontend . '/' . ltrim($heroImage ?: $defaultImage, '/') }}" alt="" width="160" height="90" class="rounded border object-fit-cover flex-shrink-0" onerror="this.style.display='none'">
                                        <div class="flex-grow-1">
                                            <input type="file" id="hero_image" name="hero_image" accept="image/jpeg,image/png,image/webp" class="form-control @error('hero_image') is-invalid @enderror">
                                            @error('hero_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            <div class="form-text">Landscape photo, about 1600×1200, JPG, PNG or WEBP up to 5 MB. It sits on the right of the banner; the text covers the left side.</div>
                                            @if ($heroImage)
                                                <div class="form-check mt-2">
                                                    <input class="form-check-input" type="checkbox" value="1" id="remove_hero_image" name="remove_hero_image">
                                                    <label class="form-check-label" for="remove_hero_image">Go back to the default image</label>
                                                </div>
                                            @else
                                                <div class="form-text">Currently using the default image.</div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i> Save Page Content</button>
            <a href="{{ $frontend }}/priests" target="_blank" rel="noopener" class="btn btn-outline-secondary">View on Website</a>
        </div>
    </form>
</div>
@endsection
