{{-- Contact details, photo, bio and prices: what the team checks on the call before approving. --}}
@php $photo = $pujari->user?->profile?->profile_photo; @endphp
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h5 mb-0"><i class="bi bi-telephone me-2 text-primary"></i>Contact & Services</h2>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.verifications.pujaris.edit', $pujari) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit details</a>
            <a href="{{ route('admin.verifications.pujaris.edit', $pujari) }}#poojas" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-check me-1"></i>Edit prices</a>
        </div>
    </div>
    <div class="card-body">
        <div class="d-flex flex-column flex-sm-row gap-3 mb-3">
            @if ($photo)
                <img src="{{ filter_var($photo, FILTER_VALIDATE_URL) ? $photo : rtrim((string) config('store.frontend_url'), '/') . '/' . ltrim($photo, '/') }}" alt="{{ $pujari->display_name }}" width="96" height="96" class="rounded-circle border object-fit-cover flex-shrink-0">
            @endif
            <div class="row g-3 flex-grow-1">
                <div class="col-md-6"><div class="text-body-secondary small">Mobile</div><div class="fw-bold">@if ($pujari->user?->mobile)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $pujari->user->mobile) }}">{{ $pujari->user->mobile }}</a>@else Not given @endif</div></div>
                <div class="col-md-6"><div class="text-body-secondary small">Email</div><div class="fw-bold text-break">{{ $pujari->user?->email ?? 'Not given' }}</div></div>
                <div class="col-md-6"><div class="text-body-secondary small">City or area</div><div class="fw-bold">{{ $pujari->location ?: 'Not given' }}</div></div>
                <div class="col-md-6"><div class="text-body-secondary small">Specialization</div><div class="fw-bold">{{ $pujari->experiences->pluck('title')->filter()->implode(', ') ?: 'Not given' }}</div></div>
                @if ($pujari->profile_status === 'submitted')
                    <div class="col-12"><div class="text-body-secondary small">Registered on the website</div><div class="fw-bold">{{ $pujari->created_at?->timezone('Asia/Kolkata')->format('d M Y, g:i A') }}</div></div>
                @endif
            </div>
        </div>
        @if ($pujari->bio)
            <div class="text-body-secondary small">About</div>
            <p class="text-break">{{ $pujari->bio }}</p>
        @endif
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Pooja</th><th class="text-end">Price</th><th class="text-end">Time</th></tr></thead>
                <tbody>
                    @forelse ($pujari->services as $service)
                        <tr>
                            <td>{{ $service->service_name }}
                                @if ($service->pooja?->status === 'pending')<a href="{{ route('admin.poojas.edit', $service->pooja) }}" class="d-inline-block"><x-status value="pending">New pooja, approve it</x-status></a>
                                @elseif ($service->pooja?->status === 'rejected')<x-status value="rejected" />
                                @elseif (! $service->is_active)<x-status value="inactive">Not shown</x-status>@endif
                            </td>
                            <td class="text-end"><div>
                                @foreach ($service->offers() as $package)
                                    <div>
                                        @if ($service->packages->isNotEmpty())<span class="text-body-secondary small">{{ $package->title }}{{ $package->includes_samagri ? ', with samagri' : '' }}</span>@endif
                                        ₹{{ number_format($package->payable(), 2) }}
                                        @if ($package->discount_price !== null)<s class="small text-body-secondary">₹{{ number_format((float) $package->price, 2) }}</s>@endif
                                    </div>
                                @endforeach
                                </div>
                            </td>
                            <td class="text-end">{{ $service->duration_minutes }} min</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-body-secondary">No poojas added yet. Devotees can book only after you add at least one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
