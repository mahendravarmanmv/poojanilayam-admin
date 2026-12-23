@extends('admin.layouts.app')

@section('title', 'Zodiac Signs')

@section('content')
<div>
    <x-page-head title="Astrology" text="The 12 rashis on the website, in this order. Hidden signs are left out.">
    <a href="{{ rtrim((string) config('store.frontend_url'), '/') . '/astrology' }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1"></i> View on Website</a>
</x-page-head>

    @include('admin.horoscopes._nav')

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>Sign</th><th>Order</th><th>Dates</th><th>Element</th><th>Ruling planet</th><th>Horoscopes</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                @forelse ($signs as $sign)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="rounded-circle bg-body-tertiary border d-inline-flex align-items-center justify-content-center fs-5 flex-shrink-0 p-2 lh-1">{{ $sign->glyph() }}</span>
                                <div>
                                    <div class="fw-semibold">{{ $sign->english_name }}</div>
                                    <small class="text-body-secondary">{{ $sign->name }}</small>
                                </div>
                            </div>
                        </td>
                        <td>{{ $sign->sort_order }}</td>
                        <td>{{ $sign->date_range ?: '—' }}</td>
                        <td>{{ $sign->element ?: '—' }}</td>
                        <td>{{ $sign->ruling_planet ?: '—' }}</td>
                        <td>{{ $sign->horoscopes_count }}</td>
                        <td><x-status :tone="$sign->status === 'active' ? 'success' : 'secondary'">{{ $sign->status === 'active' ? 'Shown' : 'Hidden' }}</x-status></td>
                        <td class="text-end"><a href="{{ route('admin.zodiac-signs.edit', $sign) }}" class="btn btn-sm btn-outline-primary">Edit</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center py-5">
                        <div class="fw-semibold mb-1">No zodiac signs yet.</div>
                        <div class="text-body-secondary small">Run the website migration <code>2026_12_11_000101_create_zodiac_signs_table</code>; it adds all 12 signs.</div>
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
