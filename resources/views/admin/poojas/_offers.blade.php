{{-- Priests who offer this pooja with their own packages. Times and prices are changed on the priest's page. --}}
<div class="mb-3">
    <div class="form-label">Priests who offer this pooja</div>
    <ul class="list-group">
        @foreach ($services as $service)
            <li class="list-group-item bg-body-tertiary">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <span class="fw-semibold">{{ $service->pujariProfile?->display_name ?? 'Priest' }} @if (! $service->is_active && ! $isRequest)<x-status value="inactive">Not shown</x-status>@endif</span>
                    <a href="{{ route('admin.verifications.pujaris.edit', $service->pujari_profile_id) }}#poojas" class="small">Change time or prices</a>
                </div>
                <div class="small mt-1"><i class="bi bi-clock me-1" aria-hidden="true"></i>{{ \App\Services\Priests\PriestPoojas::DURATIONS[$service->duration_minutes] ?? $service->duration_minutes . ' minutes' }}</div>
                <ul class="list-unstyled small mb-0 mt-1">
                    @foreach ($service->offers() as $package)
                        <li class="text-break">
                            <strong>{{ $package->title }}:</strong> ₹{{ number_format($package->payable(), 2) }}
                            @if ($package->discount_price !== null)<s class="text-body-secondary">₹{{ number_format((float) $package->price, 2) }}</s>@endif
                            @if ($package->includes_samagri)<span class="text-body-secondary">samagri included</span>@endif
                            @if ($package->description)<span class="d-block text-body-secondary">{{ $package->description }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            </li>
        @endforeach
    </ul>
</div>
