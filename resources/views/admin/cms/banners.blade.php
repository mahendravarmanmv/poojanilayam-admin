@extends('admin.layouts.app')
@section('title', 'CMS Banners')

@section('content')
<x-page-head title="Banners" text="Banner pictures of the website." />

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Image</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($banners as $b)
                        <tr>
                            <td class="fw-bold">{{ $b->title }}</td>
                            <td><a href="{{ $b->image_url }}" target="_blank" class="small text-break">{{ $b->image_url }}</a></td>
                            <td><span class="badge {{ $b->is_active ? 'bg-success' : 'bg-secondary' }} rounded-pill">{{ $b->is_active ? 'Active' : 'Disabled' }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="text-center py-4 text-body-secondary">No banners created yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($banners->hasPages())<div class="card-footer">{{ $banners->links() }}</div>@endif
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-header">
                <h2 class="h5 mb-0">Create Banner</h2>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.cms.banners.store') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Banner Title</label>
                        <input type="text" name="title" class="form-control" required placeholder="E.g., Diwali Festive Pooja Booking">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Image URL / Path</label>
                        <input type="text" name="image_url" class="form-control" required placeholder="https://... or /storage/banners/...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Link URL</label>
                        <input type="text" name="link_url" class="form-control" placeholder="/poojas/special-diwali">
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="bannerActive" checked>
                        <label class="form-check-label small fw-semibold" for="bannerActive">Display on Homepage</label>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Save Banner</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection