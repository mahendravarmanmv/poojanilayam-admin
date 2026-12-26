{{-- What the priest sent through their private link: old beside new, until the team decides. --}}
@if ($priestUpdate?->details)
    @php $site = rtrim((string) config('store.frontend_url'), '/'); @endphp
    <form action="{{ route('admin.verifications.pujaris.update-link.decide', $pujari) }}" method="POST" class="card border-warning shadow-sm rounded-4 mb-4" id="priest-changes-card">
        {{-- Starts a little above the card, so the sticky top bar does not cover its title --}}
        <span id="priest-changes" class="position-absolute bottom-100 pt-5 pb-4 pe-none"></span>
        @csrf
        <input type="hidden" name="version" value="{{ $priestUpdate->version() }}">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h5 mb-0"><i class="bi bi-arrow-left-right me-2 text-primary"></i>The priest changed these details</h2>
            <span class="small text-body-secondary">Sent <x-time :at="$priestUpdate->submitted_at" /></span>
        </div>
        <div class="card-body">
            <p class="text-body-secondary small">Nothing has changed yet. Untick what you do not want, then accept.</p>
            @foreach (\App\Services\Admin\PriestChanges::compare($pujari, $priestUpdate->details) as $key => $row)
                <div class="border rounded-3 p-3 mb-3">
                    <div class="form-check mb-2">
                        <input type="checkbox" class="form-check-input" id="accept_{{ $key }}" name="accept[]" value="{{ $key }}" checked>
                        <label class="form-check-label fw-semibold" for="accept_{{ $key }}">{{ $row['label'] }}</label>
                    </div>
                    <div class="row g-3">
                        @foreach (['old' => 'Now', 'new' => 'New'] as $side => $heading)
                            <div class="col-6">
                                <div class="small text-body-secondary mb-1">{{ $heading }}</div>
                                @if ($key === 'photo' && $row[$side] !== ['Not given'])
                                    @php $src = filter_var($row[$side][0], FILTER_VALIDATE_URL) ? $row[$side][0] : $site . '/' . ltrim($row[$side][0], '/'); @endphp
                                    <a href="{{ $src }}" target="_blank" rel="noopener"><img src="{{ $src }}" alt="{{ $heading }} photo" width="120" height="120" class="rounded-3 border object-fit-cover"></a>
                                @else
                                    <ul class="list-unstyled mb-0 {{ $side === 'new' ? 'fw-semibold' : '' }}">
                                        @foreach ($row[$side] as $line)<li class="text-break mb-1">{!! nl2br(e($line)) !!}</li>@endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" name="decision" value="accept" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Accept ticked details</button>
                <button type="submit" name="decision" value="refuse" class="btn btn-outline-danger">Do not accept</button>
            </div>
        </div>
    </form>
@endif
