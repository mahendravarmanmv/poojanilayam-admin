@extends('admin.layouts.app')
@section('title', 'Manage Temple: ' . $temple->name)

@section('content')
<x-page-head :title="$temple->name" :back="route('admin.temples.index')" back-text="Back to temples" />

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header">
                <h2 class="h5 mb-0"><i class="bi bi-info-circle me-2 text-primary"></i>Temple Information</h2>
            </div>
            <div class="card-body">
                <p class="text-body-secondary">{{ $temple->profile->description ?? 'No detailed description available.' }}</p>
                <div class="row g-2 small">
                    <div class="col-md-6"><strong>Address:</strong> {{ $temple->profile->address ?? 'N/A' }}</div>
                    <div class="col-md-6"><strong>Established:</strong> {{ $temple->profile->established_year ?? 'Historical' }}</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header">
                <h2 class="h5 mb-0"><i class="bi bi-patch-check me-2 text-primary"></i>Verification Status</h2>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.temples.verify', $temple) }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="verified" {{ $temple->is_verified ? 'selected' : '' }}>Verified</option>
                            <option value="rejected">Rejected</option>
                            <option value="pending" {{ !$temple->is_verified ? 'selected' : '' }}>Pending</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" rows="3" class="form-control" required placeholder="Verification notes"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Update Status</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection