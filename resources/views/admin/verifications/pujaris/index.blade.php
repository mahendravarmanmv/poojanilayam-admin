@extends('admin.layouts.app')
@section('title', 'Priests & Pujaris Management')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 fw-bold mb-0">Priests & Pujaris Management</h1>
    <a href="{{ route('admin.verifications.pujaris.create') }}" class="btn btn-primary">
        <i class="bi bi-person-plus-fill me-1"></i> Add New Priest
    </a>
</div>

<!-- Link priests use to register themselves on the website -->
@php $joinUrl = rtrim((string) config('store.frontend_url'), '/') . '/join-as-priest'; @endphp
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body">
        <label for="priestJoinLink" class="form-label fw-semibold mb-1">Priest registration link</label>
        <p class="small text-body-secondary mb-2">Send this link to a priest. They fill in their details and appear here as Pending until you approve them.</p>
        <div class="input-group">
            <input type="text" id="priestJoinLink" class="form-control" value="{{ $joinUrl }}" readonly>
            <button type="button" class="btn btn-outline-primary" id="priestJoinCopy"><i class="bi bi-clipboard me-1"></i><span>Copy</span></button>
            <a href="https://wa.me/?text={{ rawurlencode('Namaste. Please register as a priest on Pooja Go here: ' . $joinUrl) }}" target="_blank" rel="noopener" class="btn btn-outline-success"><i class="bi bi-whatsapp"></i><span class="d-none d-sm-inline ms-1">WhatsApp</span></a>
        </div>
    </div>
</div>

<!-- Search & Status Filter -->
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.verifications.pujaris.index') }}" class="row g-2">
            <div class="col-md-6">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search by priest name, mobile, email...">
            </div>
            <div class="col-md-4">
                <select name="status" class="form-select">
                    <option value="">All Verification Statuses</option>
                    @foreach(['pending', 'approved', 'rejected'] as $st)
                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-filter me-1"></i> Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Priest Name</th>
                    <th>Contact Phone</th>
                    <th>Email</th>
                    <th>Experience</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pujaris as $p)
                <tr>
                    <td class="fw-bold">{{ $p->display_name }}@if ($p->user && $p->user->name !== $p->display_name)<span class="d-block small fw-normal text-body-secondary">{{ $p->user->name }}</span>@endif</td>
                    <td>{{ $p->user->mobile ?? 'N/A' }}</td>
                    <td>{{ $p->user->email ?? 'N/A' }}</td>
                    <td>{{ $p->experience_years ?? 0 }} Years</td>
                    <td>
                        <span class="badge {{ $p->verification_status === 'approved' ? 'bg-success' : ($p->verification_status === 'pending' ? 'bg-warning text-dark' : 'bg-danger') }}">
                            {{ ucfirst($p->verification_status) }}
                        </span>
                        @if ($p->profile_status === 'submitted')
                            <span class="d-block small text-body-secondary mt-1">From website</span>
                        @elseif ($p->verification_status === 'approved' && ! $p->is_active)
                            <span class="d-block small text-body-secondary mt-1">Switched off</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('admin.verifications.pujaris.show', $p) }}" class="btn btn-sm btn-outline-info me-1" title="View Dossier">
                            <i class="bi bi-eye"></i>
                        </a>
                        <a href="{{ route('admin.verifications.pujaris.edit', $p) }}" class="btn btn-sm btn-outline-secondary me-1" title="Edit Priest">
                            <i class="bi bi-pencil"></i>
                        </a>
						<a href="{{ route('admin.verifications.pujaris.services.index', $p->id) }}"
						class="btn btn-sm btn-outline-primary me-1"
						title="Manage Services">
						<i class="bi bi-list-check"></i>
						</a>

						<a href="{{ route('admin.verifications.pujaris.availability.index', $p->id) }}"
						class="btn btn-sm btn-outline-success me-1"
						title="Manage Availability">
						<i class="bi bi-calendar-week"></i>
						</a>
                        <form action="{{ route('admin.verifications.pujaris.destroy', $p) }}" method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this priest profile?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Priest">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-4 text-muted">No priests found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-body py-3">
        {{ $pujaris->links() }}
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.getElementById('priestJoinCopy').addEventListener('click', function () {
        const field = document.getElementById('priestJoinLink');
        const label = this.querySelector('span');
        const done = () => { label.textContent = 'Copied'; setTimeout(() => { label.textContent = 'Copy'; }, 2000); };
        field.select();
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(field.value).then(done, () => {});
        } else if (document.execCommand('copy')) {
            done();
        }
    });
</script>
@endpush
