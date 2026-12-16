@extends('admin.layouts.app')

@section('title', 'Horoscope ' . $day->format('d M Y'))

@section('content')
@php
    $areas = [
        'love' => ['Love', 'bi-heart'],
        'career' => ['Career', 'bi-briefcase'],
        'finance' => ['Finance', 'bi-currency-rupee'],
        'health' => ['Health', 'bi-heart-pulse'],
        'family' => ['Family', 'bi-house-heart'],
    ];
    $value = function ($sign, string $field, $default = '') use ($entries, $copied) {
        $source = $entries[$sign->id] ?? $copied[$sign->id] ?? null;
        $stored = $source?->{$field};
        if ($field === 'rating' && $stored !== null) {
            $stored = rtrim(rtrim(number_format((float) $stored, 1, '.', ''), '0'), '.');
        }
        return old("entries.{$sign->id}.{$field}", $stored ?? $default);
    };
@endphp
<div class="container-fluid py-3">
    <div class="mb-3">
        <a href="{{ route('admin.horoscopes.index', ['month' => $day->format('Y-m')]) }}" class="text-decoration-none small">&larr; Back to all dates</a>
    </div>

    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('admin.horoscopes.edit', $day->copy()->subDay()->toDateString()) }}" class="btn btn-outline-secondary" aria-label="Previous date"><i class="bi bi-chevron-left"></i></a>
            <div>
                <h1 class="h3 fw-bold mb-0">Horoscope for {{ $day->format('d F Y') }}</h1>
                <small class="text-muted">{{ $day->format('l') }} @if($day->isToday()) · <span class="text-primary fw-semibold">Today</span>@endif · {{ $entries->count() }} of {{ $signs->count() }} signs written</small>
            </div>
            <a href="{{ route('admin.horoscopes.edit', $day->copy()->addDay()->toDateString()) }}" class="btn btn-outline-secondary" aria-label="Next date"><i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if ($entries->isEmpty() && $previousFilled && ! $copyFrom)
                <a href="{{ route('admin.horoscopes.edit', ['date' => $day->toDateString(), 'copy_from' => $previousFilled->toDateString()]) }}" class="btn btn-outline-primary">
                    <i class="bi bi-files me-1"></i> Start from {{ $previousFilled->format('d M') }}
                </a>
            @endif
            <a href="{{ rtrim((string) config('store.frontend_url'), '/') }}/astrology?date={{ $day->toDateString() }}#select-date" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                <i class="bi bi-box-arrow-up-right me-1"></i> Preview on website
            </a>
        </div>
    </div>

    @if ($copyFrom)
        <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i> The form is filled from {{ $copyFrom->format('d M Y') }}. Edit what changes, then save. Nothing is saved for {{ $day->format('d M') }} until you press Save.</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <p class="text-muted small mb-3">
        Only the <strong>summary</strong> is required for a sign; it is shown on the sign's card. The other fields appear when visitors open the sign.
        Clearing a sign's summary and saving removes that sign's entry for this date.
    </p>

    <form method="POST" action="{{ route('admin.horoscopes.update', $day->toDateString()) }}">
        @csrf
        @method('PUT')

        <div class="accordion shadow-sm" id="signsAccordion">
            @foreach ($signs as $sign)
                @php
                    $has = isset($entries[$sign->id]);
                    $hasError = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, "entries.{$sign->id}."));
                    $open = $hasError || ($loop->first && ! $errors->any());
                    $status = $value($sign, 'status', 'published');
                @endphp
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button {{ $open ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#sign-{{ $sign->id }}" aria-expanded="{{ $open ? 'true' : 'false' }}">
                            <span class="fs-4 me-3" aria-hidden="true">{{ $sign->glyph() }}</span>
                            <span class="flex-grow-1">
                                <span class="fw-semibold">{{ $sign->english_name }}</span>
                                <small class="text-muted ms-1">{{ $sign->name }}</small>
                                @if ($sign->status !== 'active')<span class="badge text-bg-secondary ms-1">Hidden sign</span>@endif
                            </span>
                            @if ($hasError)
                                <span class="badge text-bg-danger me-2">Check</span>
                            @elseif ($has)
                                <span class="badge text-bg-{{ $entries[$sign->id]->status === 'published' ? 'success' : 'secondary' }} me-2">{{ ucfirst($entries[$sign->id]->status) }}</span>
                            @else
                                <span class="badge text-bg-light border text-muted me-2">Empty</span>
                            @endif
                        </button>
                    </h2>
                    <div id="sign-{{ $sign->id }}" class="accordion-collapse collapse {{ $open ? 'show' : '' }}">
                        <div class="accordion-body">
                            @php $p = "entries[{$sign->id}]"; $e = "entries.{$sign->id}"; @endphp
                            <div class="row g-3">
                                <div class="col-12 col-lg-8">
                                    <label class="form-label fw-semibold" for="summary-{{ $sign->id }}">Summary <span class="text-muted fw-normal small">(card text, up to 300 characters)</span></label>
                                    <textarea id="summary-{{ $sign->id }}" name="{{ $p }}[summary]" rows="2" maxlength="300" class="form-control @error("{$e}.summary") is-invalid @enderror" placeholder="Good opportunities at work. Stay confident.">{{ $value($sign, 'summary') }}</textarea>
                                    @error("{$e}.summary")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-6 col-lg-2">
                                    <label class="form-label fw-semibold" for="rating-{{ $sign->id }}">Rating</label>
                                    <select id="rating-{{ $sign->id }}" name="{{ $p }}[rating]" class="form-select @error("{$e}.rating") is-invalid @enderror">
                                        <option value="">No rating</option>
                                        @foreach (['5', '4.5', '4', '3.5', '3', '2.5', '2', '1.5', '1', '0.5'] as $r)
                                            <option value="{{ $r }}" @selected((string) $value($sign, 'rating') === $r)>{{ $r }} ★</option>
                                        @endforeach
                                    </select>
                                    @error("{$e}.rating")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-6 col-lg-2">
                                    <label class="form-label fw-semibold" for="status-{{ $sign->id }}">Status</label>
                                    <select id="status-{{ $sign->id }}" name="{{ $p }}[status]" class="form-select">
                                        <option value="published" @selected($status === 'published')>Published</option>
                                        <option value="draft" @selected($status === 'draft')>Draft</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label fw-semibold" for="overview-{{ $sign->id }}">Overview <span class="text-muted fw-normal small">(optional, shown at the top of the sign's reading)</span></label>
                                    <textarea id="overview-{{ $sign->id }}" name="{{ $p }}[overview]" rows="2" class="form-control @error("{$e}.overview") is-invalid @enderror">{{ $value($sign, 'overview') }}</textarea>
                                    @error("{$e}.overview")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                @foreach ($areas as $field => [$label, $icon])
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <label class="form-label" for="{{ $field }}-{{ $sign->id }}"><i class="bi {{ $icon }} me-1 text-primary"></i>{{ $label }}</label>
                                        <textarea id="{{ $field }}-{{ $sign->id }}" name="{{ $p }}[{{ $field }}]" rows="2" class="form-control @error("{$e}.{$field}") is-invalid @enderror">{{ $value($sign, $field) }}</textarea>
                                        @error("{$e}.{$field}")<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                @endforeach
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="lucky_number-{{ $sign->id }}">Lucky number</label>
                                    <input id="lucky_number-{{ $sign->id }}" name="{{ $p }}[lucky_number]" maxlength="30" class="form-control @error("{$e}.lucky_number") is-invalid @enderror" value="{{ $value($sign, 'lucky_number') }}" placeholder="7">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="lucky_color-{{ $sign->id }}">Lucky colour</label>
                                    <input id="lucky_color-{{ $sign->id }}" name="{{ $p }}[lucky_color]" maxlength="60" class="form-control @error("{$e}.lucky_color") is-invalid @enderror" value="{{ $value($sign, 'lucky_color') }}" placeholder="Saffron">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="lucky_time-{{ $sign->id }}">Lucky time</label>
                                    <input id="lucky_time-{{ $sign->id }}" name="{{ $p }}[lucky_time]" maxlength="60" class="form-control @error("{$e}.lucky_time") is-invalid @enderror" value="{{ $value($sign, 'lucky_time') }}" placeholder="10:30 AM – 12:00 PM">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="d-flex flex-wrap gap-2 mt-4 position-sticky bottom-0 bg-light py-3 border-top">
            <button type="submit" name="after_save" value="stay" class="btn btn-primary"><i class="bi bi-check2 me-1"></i> Save {{ $day->format('d M') }}</button>
            <button type="submit" name="after_save" value="next" class="btn btn-outline-primary">Save and write {{ $day->copy()->addDay()->format('d M') }} <i class="bi bi-arrow-right ms-1"></i></button>
            <a href="{{ route('admin.horoscopes.index', ['month' => $day->format('Y-m')]) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>
@endsection
