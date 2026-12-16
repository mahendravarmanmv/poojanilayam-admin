@extends('admin.layouts.app')

@section('title', 'Astrology Page Content')

@section('content')
@php $frontend = rtrim((string) config('store.frontend_url'), '/'); @endphp
<div class="container-fluid py-3">
    <div class="mb-3">
        <h1 class="h3 fw-bold mb-1">Astrology</h1>
        <p class="text-muted mb-0">Texts and banner image of the website's Astrology page.</p>
    </div>

    @include('admin.horoscopes._nav')

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ route('admin.astrology-page.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="row g-4">
            @foreach ([
                'Top banner' => ['astrology.hero_eyebrow', 'astrology.hero_title', 'astrology.hero_subtitle', 'astrology.hero_button_text'],
                'Horoscope section' => ['astrology.section_title', 'astrology.empty_message'],
                'Bottom banner' => ['astrology.cta_eyebrow', 'astrology.cta_title', 'astrology.cta_text', 'astrology.cta_button_text'],
            ] as $group => $keys)
                <div class="col-12 col-xl-6">
                    <div class="card border-0 shadow-sm rounded-4 h-100">
                        <div class="card-header bg-body fw-semibold">{{ $group }}</div>
                        <div class="card-body">
                            @foreach ($keys as $key)
                                @php
                                    [$label, $type, $default, $max, $help] = $fields[$key];
                                    $name = str_replace('astrology.', '', $key);
                                @endphp
                                <div class="mb-3">
                                    <label for="{{ $name }}" class="form-label">{{ $label }}</label>
                                    @if ($type === 'textarea')
                                        <textarea id="{{ $name }}" name="{{ $name }}" rows="3" maxlength="{{ $max }}" class="form-control @error($name) is-invalid @enderror" required>{{ old($name, $values[$key]) }}</textarea>
                                    @else
                                        <input type="text" id="{{ $name }}" name="{{ $name }}" maxlength="{{ $max }}" class="form-control @error($name) is-invalid @enderror" value="{{ old($name, $values[$key]) }}" required>
                                    @endif
                                    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if ($help)<div class="form-text">{{ $help }}</div>@endif
                                </div>
                            @endforeach

                            @if ($group === 'Top banner')
                                <div class="mb-1">
                                    <label for="hero_image" class="form-label">Banner image <span class="text-muted small">(optional)</span></label>
                                    <div class="d-flex align-items-start gap-3">
                                        <img src="{{ $frontend . '/' . ltrim($heroImage ?: 'images/astrology-hero.webp', '/') }}" alt="" width="160" height="90" class="rounded border object-fit-cover flex-shrink-0" onerror="this.classList.add('d-none')">
                                        <div class="flex-grow-1">
                                            <input type="file" id="hero_image" name="hero_image" accept="image/jpeg,image/png,image/webp" class="form-control @error('hero_image') is-invalid @enderror">
                                            @error('hero_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            <div class="form-text">Wide image, about 1920×700, JPG, PNG or WEBP up to 5 MB. Keep the left side calm: the text sits there.</div>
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
            <a href="{{ $frontend }}/astrology" target="_blank" rel="noopener" class="btn btn-outline-secondary">View on Website</a>
        </div>
    </form>
</div>
@endsection
