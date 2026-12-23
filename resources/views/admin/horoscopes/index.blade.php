@extends('admin.layouts.app')

@section('title', 'Daily Horoscopes')

@section('content')
<div>
    <x-page-head title="Astrology" text="Write the horoscope for each date. Published entries show on the website's Astrology page.">
        <form method="GET" action="{{ route('admin.horoscopes.index') }}" class="d-flex gap-2" data-horoscope-date="{{ url('admin/horoscopes') }}">
            <input type="date" name="date" class="form-control" value="{{ today('Asia/Kolkata')->toDateString() }}" required aria-label="Date to write">
            <button class="btn btn-primary text-nowrap"><i class="bi bi-pencil me-1"></i> Write for date</button>
        </form>
    </x-page-head>

    @include('admin.horoscopes._nav')


    @if ($upcomingMissing->isNotEmpty())
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span>Not complete for the next 7 days:</span>
            @foreach ($upcomingMissing as $missing)
                <a href="{{ route('admin.horoscopes.edit', $missing->toDateString()) }}" class="badge bg-secondary-subtle text-decoration-none text-secondary-emphasis rounded-pill">
                    {{ $missing->isToday() ? 'Today' : ($missing->isTomorrow() ? 'Tomorrow' : $missing->format('D d M')) }}
                </a>
            @endforeach
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header d-flex align-items-center justify-content-between">
            <a href="{{ route('admin.horoscopes.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="btn btn-sm btn-outline-secondary" aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
            <div class="text-center">
                <div class="fw-semibold">{{ $month->format('F Y') }}</div>
                <small class="text-body-secondary">{{ $signCount }} active signs per date</small>
            </div>
            <a href="{{ route('admin.horoscopes.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="btn btn-sm btn-outline-secondary" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>Date</th><th>Signs written</th><th>Published</th><th>Status</th><th>Last updated</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                @foreach ($days as $row)
                    @php
                        $date = $row['date'];
                        $state = $row['total'] === 0 ? 'empty' : ($row['published'] >= $signCount ? 'complete' : 'partial');
                    @endphp
                    <tr class="{{ $date->isToday() ? 'table-primary' : '' }}">
                        <td class="text-nowrap">
                            <span class="fw-semibold">{{ $date->format('d M Y') }}</span>
                            <small class="text-body-secondary ms-1">{{ $date->format('D') }}</small>
                            @if ($date->isToday())<span class="badge text-bg-primary ms-1 rounded-pill">Today</span>@endif
                        </td>
                        <td>{{ $row['total'] }} / {{ $signCount }}</td>
                        <td>{{ $row['published'] }}</td>
                        <td>
                            @if ($state === 'complete')
                                <x-status tone="success">Complete</x-status>
                            @elseif ($state === 'partial')
                                <x-status tone="warning">Partial</x-status>
                            @else
                                <x-status tone="secondary">Not written</x-status>
                            @endif
                        </td>
                        <td><small class="text-body-secondary">{{ $row['last_updated']?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</small></td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.horoscopes.edit', $date->toDateString()) }}" class="btn btn-sm {{ $row['total'] ? 'btn-outline-primary' : 'btn-primary' }}">
                                {{ $row['total'] ? 'Edit' : 'Write' }}
                            </a>
                            @if ($row['total'])
                                <form method="POST" action="{{ route('admin.horoscopes.destroy', $date->toDateString()) }}" class="d-inline" data-confirm="Delete all {{ $row['total'] }} horoscope entries for {{ $date->format('d M Y') }}? This cannot be undone.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelector('[data-horoscope-date]').addEventListener('submit', (event) => {
    event.preventDefault();
    if (event.target.date.value) window.location = event.target.dataset.horoscopeDate + '/' + event.target.date.value + '/edit';
});
</script>
@endpush
