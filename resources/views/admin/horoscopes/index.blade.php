@extends('admin.layouts.app')

@section('title', 'Daily Horoscopes')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-column flex-md-row align-items-md-end justify-content-between gap-3 mb-3">
        <div>
            <h1 class="h3 fw-bold mb-1">Astrology</h1>
            <p class="text-muted mb-0">Write the horoscope for each date. Published entries show on the website's Astrology page for that date.</p>
        </div>
        <form method="GET" action="" class="d-flex gap-2" onsubmit="if(this.date.value){window.location='{{ url('admin/horoscopes') }}/'+this.date.value+'/edit';} return false;">
            <input type="date" name="date" class="form-control" value="{{ today('Asia/Kolkata')->toDateString() }}" required aria-label="Date to write">
            <button class="btn btn-primary text-nowrap"><i class="bi bi-pencil-square me-1"></i> Write for date</button>
        </form>
    </div>

    @include('admin.horoscopes._nav')

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @if ($upcomingMissing->isNotEmpty())
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span>Not complete for the next 7 days:</span>
            @foreach ($upcomingMissing as $missing)
                <a href="{{ route('admin.horoscopes.edit', $missing->toDateString()) }}" class="badge text-bg-light border text-decoration-none">
                    {{ $missing->isToday() ? 'Today' : ($missing->isTomorrow() ? 'Tomorrow' : $missing->format('D d M')) }}
                </a>
            @endforeach
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header bg-body d-flex align-items-center justify-content-between py-3">
            <a href="{{ route('admin.horoscopes.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="btn btn-sm btn-outline-secondary" aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
            <div class="text-center">
                <div class="fw-semibold">{{ $month->format('F Y') }}</div>
                <small class="text-muted">{{ $signCount }} active signs per date</small>
            </div>
            <a href="{{ route('admin.horoscopes.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="btn btn-sm btn-outline-secondary" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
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
                            <small class="text-muted ms-1">{{ $date->format('D') }}</small>
                            @if ($date->isToday())<span class="badge text-bg-primary ms-1">Today</span>@endif
                        </td>
                        <td>{{ $row['total'] }} / {{ $signCount }}</td>
                        <td>{{ $row['published'] }}</td>
                        <td>
                            @if ($state === 'complete')
                                <span class="badge text-bg-success">Complete</span>
                            @elseif ($state === 'partial')
                                <span class="badge text-bg-warning">Partial</span>
                            @else
                                <span class="badge text-bg-light border text-muted">Not written</span>
                            @endif
                        </td>
                        <td><small class="text-muted">{{ $row['last_updated']?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}</small></td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.horoscopes.edit', $date->toDateString()) }}" class="btn btn-sm {{ $row['total'] ? 'btn-outline-primary' : 'btn-primary' }}">
                                {{ $row['total'] ? 'Edit' : 'Write' }}
                            </a>
                            @if ($row['total'])
                                <form method="POST" action="{{ route('admin.horoscopes.destroy', $date->toDateString()) }}" class="d-inline" onsubmit="return confirm('Delete all {{ $row['total'] }} horoscope entries for {{ $date->format('d M Y') }}? This cannot be undone.');">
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
