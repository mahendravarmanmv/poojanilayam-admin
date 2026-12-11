@extends('admin.layouts.app')

@section('title', 'Zodiac Signs')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-3">
        <h1 class="h3 mb-1">Astrology</h1>
        <p class="text-muted mb-0">The 12 rashis shown on the website, in this order. Hidden signs are left out of the page.</p>
    </div>

    @include('admin.horoscopes._nav')

    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th class="text-center">Order</th><th>Sign</th><th>Dates</th><th>Element</th><th>Ruling planet</th><th>Horoscopes</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                @forelse ($signs as $sign)
                    <tr>
                        <td class="text-center">{{ $sign->sort_order }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="rounded-circle bg-light border d-inline-flex align-items-center justify-content-center fs-5 flex-shrink-0" style="width:42px;height:42px">{{ $sign->glyph() }}</span>
                                <div>
                                    <div class="fw-semibold">{{ $sign->english_name }}</div>
                                    <small class="text-muted">{{ $sign->name }}</small>
                                </div>
                            </div>
                        </td>
                        <td>{{ $sign->date_range ?: '—' }}</td>
                        <td>{{ $sign->element ?: '—' }}</td>
                        <td>{{ $sign->ruling_planet ?: '—' }}</td>
                        <td>{{ $sign->horoscopes_count }}</td>
                        <td><span class="badge text-bg-{{ $sign->status === 'active' ? 'success' : 'secondary' }}">{{ $sign->status === 'active' ? 'Shown' : 'Hidden' }}</span></td>
                        <td class="text-end"><a href="{{ route('admin.zodiac-signs.edit', $sign) }}" class="btn btn-sm btn-outline-primary">Edit</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-5">
                        <div class="fw-semibold mb-1">No zodiac signs yet.</div>
                        <div class="text-muted small">Run the website migration <code>2026_12_11_000101_create_zodiac_signs_table</code>; it adds all 12 signs.</div>
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
