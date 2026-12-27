@extends('admin.layouts.app')
@section('title', 'Priests')

@section('content')
@php
    $site = rtrim((string) config('store.frontend_url'), '/');
    $joinUrl = $site . '/join-as-priest';
@endphp
<x-page-head title="Priests" text="Approved, active priests appear on the website.">
    <a href="{{ route('admin.verifications.pujaris.create') }}" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i> Add priest</a>
</x-page-head>

{{-- Link priests use to register themselves on the website --}}
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body row g-3 align-items-center">
        <div class="col-12 col-xl-5"><label for="priestJoinLink" class="fw-semibold">Priest registration link</label><div class="small text-body-secondary">Priests fill in their details themselves and wait here as Pending until you approve them.</div></div>
        <div class="col-12 col-xl-7">
            <div class="input-group">
                <input type="text" id="priestJoinLink" class="form-control" value="{{ $joinUrl }}" readonly>
                <button type="button" class="btn btn-outline-primary" id="priestJoinCopy"><i class="bi bi-clipboard me-1"></i><span>Copy</span></button>
                <a href="https://wa.me/?text={{ rawurlencode('Namaste. Please register as a priest on Pooja Go here: ' . $joinUrl) }}" target="_blank" rel="noopener" class="btn btn-outline-success" aria-label="Send on WhatsApp"><i class="bi bi-whatsapp"></i><span class="d-none d-sm-inline ms-1">WhatsApp</span></a>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <x-filters :action="route('admin.verifications.pujaris.index')" :fields="['search', 'status', 'changes']">
        <div class="col-12 col-sm-8 col-xl"><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search name, phone or email" aria-label="Search name, phone or email"></div>
        <div class="col-12 col-sm-4 col-xl-3"><select name="status" class="form-select" aria-label="Status" data-auto-submit><option value="">All statuses</option>@foreach (['pending', 'approved', 'rejected'] as $st)<option value="{{ $st }}" @selected(request('status') === $st)>{{ ucfirst($st) }}</option>@endforeach</select></div>
    </x-filters>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Priest</th><th>Contact</th><th>Experience</th><th>Registered</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                @forelse ($pujaris as $p)
                    @php $photo = $p->user?->profile?->profile_photo; @endphp
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <x-thumb :src="$photo ? (filter_var($photo, FILTER_VALIDATE_URL) ? $photo : $site . '/' . ltrim($photo, '/')) : null" :alt="$p->display_name" icon="person" />
                                <div><a href="{{ route('admin.verifications.pujaris.show', $p) }}" class="fw-semibold text-body">{{ $p->display_name }}</a>@if ($p->user && $p->user->name !== $p->display_name)<div class="small text-body-secondary">{{ $p->user->name }}</div>@endif</div>
                            </div>
                        </td>
                        <td><div>{{ $p->user->mobile ?? 'No phone' }}<div class="small text-body-secondary text-break">{{ $p->user->email ?? '' }}</div></div></td>
                        <td class="text-nowrap">{{ $p->experience_years ?? 0 }} years</td>
                        <td><div class="text-nowrap"><x-time :at="$p->created_at" format="d M Y" /><div class="small text-body-secondary"><x-time :at="$p->created_at" format="g:i A" none="" /></div></div></td>
                        <td>
                            <div>
                                <x-status :value="$p->verification_status" />
                                @if ($p->profile_status === 'submitted')<div class="small text-body-secondary mt-1">From website</div>@elseif ($p->verification_status === 'approved' && ! $p->is_active)<div class="small text-body-secondary mt-1">Switched off</div>@endif
                                @if ($hasUpdates && $p->priestUpdate?->submitted_at)<a href="{{ route('admin.verifications.pujaris.show', $p) }}#priest-changes" class="d-block small fw-semibold mt-1">Changes to check</a>@endif
                            </div>
                        </td>
                        <td>
                            <div class="d-flex justify-content-end gap-2">
                                <a href="{{ route('admin.verifications.pujaris.show', $p) }}" class="btn btn-sm btn-outline-primary">Open</a>
                                <div class="dropdown">
                                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="dropdown" data-bs-strategy="fixed" aria-expanded="false" aria-label="More for {{ $p->display_name }}"><i class="bi bi-three-dots-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="{{ route('admin.verifications.pujaris.edit', $p) }}"><i class="bi bi-pencil me-2"></i>Edit details</a></li>
                                        <li><a class="dropdown-item" href="{{ route('admin.verifications.pujaris.services.index', $p->id) }}"><i class="bi bi-list-check me-2"></i>Services and prices</a></li>
                                        <li><a class="dropdown-item" href="{{ route('admin.verifications.pujaris.availability.index', $p->id) }}"><i class="bi bi-calendar-week me-2"></i>Availability</a></li>
                                        @if ($hasUpdates)<li><a class="dropdown-item" href="{{ route('admin.verifications.pujaris.show', $p) }}#update-link"><i class="bi bi-link-45deg me-2"></i>Update link to share</a></li>@endif
                                        <li><hr class="dropdown-divider"></li>
                                        <li><form action="{{ route('admin.verifications.pujaris.destroy', $p) }}" method="POST" data-confirm="Delete the priest {{ $p->display_name }}? A priest with bookings is switched off instead, and the bookings are kept." data-confirm-yes="Delete">@csrf @method('DELETE')<button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete</button></form></li>
                                    </ul>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="person-check" title="No priests found">Change the search, or add a priest.</x-empty></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($pujaris->hasPages())<div class="card-footer">{{ $pujaris->links() }}</div>@endif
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
