@extends('admin.layouts.app')
@section('title', 'Match priest poojas')

@section('content')
<x-page-head title="Match priest poojas" text="Put the poojas priests typed themselves into the one pooja list, with the correct name." :back="route('admin.poojas.index')" back-text="Back to poojas" />

<x-panel title="1. Correct the names" icon="spellcheck" text="Write the same correct name for different spellings and they become one pooja. Each priest keeps their own price, time and bookings." class="mb-4">
    @if ($names->isEmpty())
        <x-empty icon="check2-circle" title="Everything is matched">Every priest pooja is linked to the pooja list.</x-empty>
    @else
        <form action="{{ route('admin.priest-poojas.link') }}" method="POST" data-confirm="Link the ticked poojas? Their names change on the website now. Prices stay the same." data-confirm-yes="Link poojas">
            @csrf
            <datalist id="poojaNames">@foreach ($listed as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Priest wrote</th><th>Correct name</th><th>Category</th></tr></thead>
                    <tbody>
                        @foreach ($names->values() as $row)
                            @php $at = "rows.{$loop->index}"; $field = "rows[{$loop->index}]"; @endphp
                            <tr>
                                <td>
                                    <div class="form-check mb-0 text-start">
                                        <input type="hidden" name="{{ $field }}[typed]" value="{{ $row['typed'] }}">
                                        <input type="checkbox" class="form-check-input" id="use{{ $loop->index }}" name="{{ $field }}[use]" value="1" @checked(old('rows') === null ? $row['shown'] : old("{$at}.use"))>
                                        <label class="form-check-label fw-semibold" for="use{{ $loop->index }}">{{ $row['typed'] }}</label>
                                        @unless ($row['shown'])<div class="small text-body-secondary">Priest not on the website, so this can wait.</div>@endunless
                                        @foreach ($row['services'] as $service)
                                            <div class="small text-body-secondary">{{ $service->pujariProfile?->display_name }}: ₹{{ number_format((float) $service->price, 2) }}{{ $service->is_active ? '' : ' (not shown)' }}</div>
                                        @endforeach
                                    </div>
                                </td>
                                <td><input type="text" class="form-control" name="{{ $field }}[name]" value="{{ old("{$at}.name", $row['suggested']) }}" list="poojaNames" minlength="3" maxlength="150" autocomplete="off" aria-label="Correct name for {{ $row['typed'] }}"></td>
                                <td>
                                    <select class="form-select" name="{{ $field }}[category]" aria-label="Category for {{ $row['typed'] }}">
                                        <option value="">No category</option>
                                        @foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) old("{$at}.category", $row['category']) === (string) $category->id)>{{ $category->name }}</option>@endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small text-body-secondary">A name that is not in the list yet is added as a new pooja. The category is used only for a new pooja. Add photos afterwards under Manage Poojas.</p>
            <button type="submit" class="btn btn-primary"><i class="bi bi-link-45deg me-1"></i> Link the ticked poojas</button>
        </form>
    @endif
</x-panel>

<x-panel title="2. Archive the old poojas" icon="archive" text="Poojas in the list that no priest performs. Archived poojas leave the website; their bookings are kept and you can restore them.">
    @if ($names->contains('shown', true))
        <p class="mb-0 text-body-secondary">Finish step 1 first. Then only poojas without a priest are listed here.</p>
    @elseif ($unused->isEmpty())
        <x-empty icon="check2-circle" title="Nothing to archive">Every pooja in the list has a priest.</x-empty>
    @else
        <form action="{{ route('admin.priest-poojas.archive') }}" method="POST" data-confirm="Archive the ticked poojas? They leave the website now. Bookings are kept, and you can restore them." data-confirm-yes="Archive">
            @csrf
            <div class="row g-2 mb-3">
                @foreach ($unused as $pooja)
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="border rounded-3 px-3 py-2 h-100">
                            <div class="form-check mb-0">
                                <input type="checkbox" class="form-check-input" id="old{{ $pooja->id }}" name="poojas[]" value="{{ $pooja->id }}" @checked(! $pooja->booked)>
                                <label class="form-check-label" for="old{{ $pooja->id }}">{{ $pooja->name }}
                                    <span class="d-block small text-body-secondary">{{ $pooja->category?->name ?? 'No category' }}{{ $pooja->booked ? ', ' . $pooja->booked . ' ' . Str::plural('booking', $pooja->booked) : '' }}</span></label>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <button type="submit" class="btn btn-outline-danger"><i class="bi bi-archive me-1"></i> Archive the ticked poojas</button>
        </form>
    @endif
</x-panel>
@endsection
