@extends('admin.layouts.app')
@section('title', 'Stream Controls')

@section('content')
<x-page-head :title="$livePooja->pooja->name ?? 'Live stream'" text="Live stream controls" :back="route('admin.digital-poojas.index')" back-text="Back to digital poojas" />

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header">
                <h2 class="h5 mb-0">Broadcasting Participants</h2>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Participant</th>
                                <th>Email</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($livePooja->participants as $part)
                            <tr>
                                <td>{{ $part->user->name ?? 'Devotee' }}</td>
                                <td>{{ $part->user->email ?? 'N/A' }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="2" class="text-center py-3 text-body-secondary">No devotees joined yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header">
                <h2 class="h5 mb-0">Stream Session Status</h2>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.digital-poojas.live.update', $livePooja) }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Broadcast Status</label>
                        <select name="session_status" class="form-select" required>
                            <option value="scheduled">Scheduled</option>
                            <option value="live">Live Now</option>
                            <option value="ended">Ended</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Live Meeting URL / Stream Link</label>
                        <input type="url" name="meeting_url" class="form-control" placeholder="https://zoom.us/j/... or YouTube Live">
                    </div>
                    <button type="submit" class="btn btn-danger w-100">Save Session Settings</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection