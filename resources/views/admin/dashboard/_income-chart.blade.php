{{-- Money received per day, week or month, stacked by part of the business. SVG only, no chart library. --}}
@php
    use App\Support\Rupees;
    $top = Rupees::ceiling(max(array_column($bars, 'total')));
    $slot = 100 / count($bars);
    $fixed = match (true) { count($bars) <= 7 => 26, count($bars) <= 13 => 16, default => null };
    $labelEvery = (int) ceil(count($bars) / 6);
    $shown = array_filter(array_keys($income['parts']), fn ($part) => $income['parts'][$part]['amount'] > 0);
@endphp
<div class="d-flex flex-wrap gap-3 small mb-3">
    @foreach ($income['parts'] as $part => $info)
        <span class="d-inline-flex align-items-center gap-2 text-body-secondary"><span class="pg-key pg-fill-{{ $part }}"></span>{{ $info['label'] }}</span>
    @endforeach
</div>
<div class="position-relative">
    <svg width="100%" height="240" class="pg-chart pg-chart-tall d-block" role="img" aria-label="Money received, {{ strtolower($ranges[$range][0]) }}: {{ Rupees::full($income['total']) }}">
        @foreach ([0, 50, 100] as $line)
            <line class="pg-grid" x1="0" x2="100%" y1="{{ $line }}%" y2="{{ $line }}%" />
        @endforeach
        @foreach ($bars as $bar)
            @php
                $rows = [['', 'Total', Rupees::full($bar['total'])]];
                foreach (array_reverse($shown) as $part) { $rows[] = [$part, $income['parts'][$part]['label'], Rupees::full($bar['values'][$part])]; }
                $base = 100;
            @endphp
            <g data-tip="{{ json_encode(['title' => $bar['title'], 'rows' => $rows]) }}" tabindex="0" role="listitem" aria-label="{{ $bar['title'] }}: {{ Rupees::full($bar['total']) }}">
                <rect class="pg-band" x="{{ round($loop->index * $slot, 3) }}%" y="0" width="{{ round($slot, 3) }}%" height="100%" fill="transparent" />
                @foreach ($bar['values'] as $part => $amount)
                    @continue($amount <= 0)
                    @php $height = max(.8, $amount / $top * 100); $base -= $height; @endphp
                    @if ($fixed)
                        <rect class="pg-fill-{{ $part }}" x="{{ round(($loop->parent->index + .5) * $slot, 3) }}%" transform="translate(-{{ $fixed / 2 }} 0)" y="{{ round($base, 3) }}%" width="{{ $fixed }}" height="{{ round($height, 3) }}%" rx="3" />
                    @else
                        <rect class="pg-fill-{{ $part }}" x="{{ round(($loop->parent->index + .17) * $slot, 3) }}%" y="{{ round($base, 3) }}%" width="{{ round($slot * .66, 3) }}%" height="{{ round($height, 3) }}%" rx="3" />
                    @endif
                    <line class="pg-gap" x1="{{ round($loop->parent->index * $slot, 3) }}%" x2="{{ round(($loop->parent->index + 1) * $slot, 3) }}%" y1="{{ round($base + $height, 3) }}%" y2="{{ round($base + $height, 3) }}%" />
                @endforeach
            </g>
        @endforeach
    </svg>
    <span class="position-absolute top-0 start-0 small text-body-secondary bg-body pe-2 pg-axis">{{ Rupees::short($top) }}</span>
    <span class="position-absolute top-50 start-0 small text-body-secondary bg-body pe-2 pg-axis">{{ Rupees::short($top / 2) }}</span>
</div>
<div class="d-flex mt-2 small text-body-secondary" aria-hidden="true">
    @foreach ($bars as $bar)
        <span class="flex-fill w-0 text-center text-nowrap overflow-visible">{{ $loop->index % $labelEvery === 0 ? $bar['label'] : '' }}</span>
    @endforeach
</div>
<details class="small mt-3">
    <summary class="text-body-secondary">Show as a table</summary>
    <div class="table-responsive mt-2">
        <table class="table table-sm table-keep mb-0">
            <thead><tr><th scope="col">{{ ucfirst($ranges[$range][2]) }}</th>@foreach ($income['parts'] as $info)<th scope="col" class="text-end">{{ $info['label'] }}</th>@endforeach<th scope="col" class="text-end">Total</th></tr></thead>
            <tbody>
                @foreach (array_reverse($bars) as $bar)
                    @continue($bar['total'] <= 0)
                    <tr><td>{{ $bar['title'] }}</td>@foreach ($bar['values'] as $amount)<td class="text-end">{{ Rupees::full($amount) }}</td>@endforeach<td class="text-end fw-semibold">{{ Rupees::full($bar['total']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
