@extends('admin.layouts.app')

@section('title', 'Priests Page Content')

@section('content')
@php $frontend = rtrim((string) config('store.frontend_url'), '/'); @endphp
<div>
    <x-page-head title="Priests Page" text="Texts of the website's Priests page. Only active, approved priests are listed there.">
    <a href="{{ route('admin.verifications.pujaris.index') }}" class="btn btn-outline-secondary"><i class="bi bi-person-check me-1"></i> Priests</a>
    <a href="{{ $frontend . '/priests' }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1"></i> View on Website</a>
</x-page-head>


    <form method="POST" action="{{ route('admin.priests-page.update') }}">
        @csrf
        @method('PUT')

        <div class="row g-4">
            @foreach ($sections as $group => $names)
                <div class="col-12 col-xl-6">
                    <div class="card border-0 shadow-sm rounded-4 h-100">
                        <div class="card-header h5 mb-0">{{ $group }}</div>
                        <div class="card-body">
                            @foreach ($names as $name)
                                @php
                                    $key = 'priests_page.' . $name;
                                    [$label, $type, $default, $max, $help] = $fields[$key];
                                @endphp
                                <div class="mb-3">
                                    <label for="{{ $name }}" class="form-label">
                                        {{ $label }}
                                    </label>
                                    @if ($type === 'textarea')
                                        <textarea id="{{ $name }}" name="{{ $name }}" rows="3" maxlength="{{ $max }}" class="form-control @error($name) is-invalid @enderror" required>{{ old($name, $values[$key]) }}</textarea>
                                    @else
                                        <input type="text" id="{{ $name }}" name="{{ $name }}" maxlength="{{ $max }}" class="form-control @error($name) is-invalid @enderror" value="{{ old($name, $values[$key]) }}" required>
                                    @endif
                                    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if ($help)<div class="form-text">{{ $help }}</div>@endif
                                </div>
                            @endforeach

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
