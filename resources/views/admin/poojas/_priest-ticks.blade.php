{{-- Which priests perform this pooja. The website shows and assigns only these. $priests is null before the table exists. --}}
@if ($priests !== null)
    @php $chosenPriests = $errors->any() ? (array) old('priest_ids', []) : $tickedPriestIds; @endphp
    <fieldset class="mb-3">
        <legend class="form-label fs-6 mb-1">Priests who perform this pooja</legend>
        <input type="hidden" name="priests_shown" value="1">
        <div class="row g-2 border rounded-3 p-2 bg-body-tertiary mx-0">
            @forelse ($priests as $priest)
                @php $onWebsite = $priest->is_active && $priest->verification_status === 'approved' && $priest->profile_status !== 'incomplete'; @endphp
                <div class="col-md-6">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="priest_ids[]" value="{{ $priest->id }}" id="priest_{{ $priest->id }}" @checked(in_array($priest->id, $chosenPriests))>
                        <label class="form-check-label small text-break" for="priest_{{ $priest->id }}">
                            {{ $priest->display_name }}
                            @if (! $onWebsite)<span class="text-warning-emphasis">(not on the website now)</span>@endif
                            @if ($priest->services->isNotEmpty())<span class="d-block text-body-secondary">{{ Str::limit($priest->services->pluck('service_name')->implode(', '), 90) }}</span>@endif
                        </label>
                    </div>
                </div>
            @empty
                <div class="col-12 text-body-secondary small">No approved priests yet.</div>
            @endforelse
        </div>
        <div class="form-text">Customers can choose only a ticked priest who is free at their date and time, and the website assigns only from these. If nobody is ticked, it uses priests whose own services name this pooja.</div>
        @error('priest_ids.*')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </fieldset>
@endif
