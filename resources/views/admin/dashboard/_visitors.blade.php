{{-- Website visitors (Google Analytics). Loaded into the dashboard by its script. --}}
@if (!$configured)
    <div class="card border-0 shadow-sm ">
        <div class="card-body p-4 d-flex align-items-start gap-3">
            <span class="d-inline-flex rounded-3 bg-warning-subtle text-gold-emphasis p-2 fs-5 lh-1"><i class="bi bi-plug"></i></span>
            <div>
                <h3 class="h6 fw-bold mb-1">Google Analytics is not connected yet</h3>
                <p class="small text-body-secondary mb-0">Add <code>GA4_PROPERTY_ID</code> to the admin <code>.env</code> file and upload the service account key file. The visitor numbers then appear here.</p>
            </div>
        </div>
    </div>
@elseif (!$report)
    <div class="alert alert-warning border-0 shadow-sm  mb-0" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>Visitor numbers could not be loaded from Google. Please try again in a minute. If this continues, check the property ID, the key file and its Viewer access in Google Analytics.
    </div>
@else
    @php
        $totals = $report['totals'];
        $tiles = [
            ['Today', $totals['today'], 'calendar-day'],
            ['Yesterday', $totals['yesterday'], 'calendar-minus'],
            ['Last 7 days', $totals['week'], 'calendar-week'],
            ['Last 30 days', $totals['month'], 'calendar-month'],
        ];
        $charts = [
            'daily' => ['Daily', 'Day', $report['daily'], 'Visitors per day, last 30 days'],
            'monthly' => ['Monthly', 'Month', $report['monthly'], 'Visitors per month, last 12 months'],
        ];
        $lists = [
            ['Top pages', 'file-earmark-text', $report['pages'], 'Views'],
            ['Cities', 'geo-alt', $report['cities'], 'Visitors'],
            ['Devices', 'phone', $report['devices'], 'Visitors'],
            ['Traffic sources', 'signpost-split', $report['sources'], 'Visits'],
        ];
    @endphp

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl">
            <div class="card border-0 shadow-sm h-100 pg-peacock text-white">
                <div class="card-body p-3">
                    <div class="small fw-semibold text-white-50"><i class="bi bi-broadcast me-1"></i>Online now</div>
                    <div class="d-flex flex-wrap align-items-baseline column-gap-2 my-1">
                        <span class="fs-2 fw-bold lh-sm text-gold" data-online-now>{{ $online ? number_format($online['now']) : '-' }}</span>
                        <span class="fw-semibold" data-online-word>{{ ($online['now'] ?? 0) === 1 ? 'visitor' : 'visitors' }}</span>
                    </div>
                    <div class="small text-white-50"><span data-online-half-hour>{{ $online ? number_format($online['half_hour']) : '-' }}</span> in the last 30 min</div>
                </div>
            </div>
        </div>
        @foreach ($tiles as [$label, $total, $icon])
            <div class="col-6 col-md-3 col-xl">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3">
                        <div class="small fw-semibold text-body-secondary"><i class="bi bi-{{ $icon }} me-1"></i>{{ $label }}</div>
                        <div class="d-flex flex-wrap align-items-baseline column-gap-2 my-1">
                            <span class="fs-2 fw-bold lh-sm">{{ number_format($total['visitors']) }}</span>
                            <span class="fw-semibold">{{ $total['visitors'] === 1 ? 'visitor' : 'visitors' }}</span>
                        </div>
                        <div class="small text-body-secondary">{{ number_format($total['views']) }} page views</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm  mb-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h3 class="h6 fw-bold mb-0">Visitors over time</h3>
                <ul class="nav nav-pills small" role="tablist">
                    @foreach ($charts as $id => [$name])
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link py-1 px-3 {{ $loop->first ? 'active' : '' }}" id="visitors-{{ $id }}-tab" data-bs-toggle="pill" data-bs-target="#visitors-{{ $id }}" role="tab" aria-controls="visitors-{{ $id }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $name }}</button>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="tab-content">
                @foreach ($charts as $id => [$name, $unit, $points, $caption])
                    @php
                        $highest = max(array_column($points, 'visitors'));
                        $slot = 100 / count($points);
                    @endphp
                    <div class="tab-pane {{ $loop->first ? 'show active' : '' }}" id="visitors-{{ $id }}" role="tabpanel" aria-labelledby="visitors-{{ $id }}-tab">
                        <div class="d-flex justify-content-between small text-body-secondary mb-1">
                            <span>{{ $caption }}</span><span>Highest: {{ number_format($highest) }}</span>
                        </div>
                        {{-- Bars are sized with SVG attributes, so no chart library or custom CSS is needed. --}}
                        <svg width="100%" height="160" class="pg-chart d-block text-primary" role="img" aria-label="{{ $caption }}">
                            <line x1="0" y1="1" x2="100%" y2="1" stroke="currentColor" stroke-opacity=".12" />
                            <line x1="0" y1="50%" x2="100%" y2="50%" stroke="currentColor" stroke-opacity=".12" />
                            @foreach ($points as $point)
                                @php $height = $point['visitors'] > 0 ? max(2, $point['visitors'] / $highest * 99) : 0; @endphp
                                <rect x="{{ round(($loop->index + .15) * $slot, 3) }}%" y="{{ round(100 - $height, 2) }}%" width="{{ round($slot * .7, 3) }}%" height="{{ round($height, 2) }}%" rx="3" fill="currentColor" />
                                <rect x="{{ round($loop->index * $slot, 3) }}%" y="0" width="{{ round($slot, 3) }}%" height="100%" fill="transparent" class="pg-band" data-tip="{{ json_encode(['title' => $point['label'], 'rows' => [['', $point['visitors'] === 1 ? 'visitor' : 'visitors', number_format($point['visitors'])]]]) }}" />
                            @endforeach
                            <line x1="0" y1="159.5" x2="100%" y2="159.5" stroke="currentColor" stroke-opacity=".35" />
                        </svg>
                        <div class="d-flex justify-content-between small text-body-secondary mt-1">
                            <span>{{ $points[0]['label'] }}</span>
                            <span>{{ $points[intdiv(count($points), 2)]['label'] }}</span>
                            <span>{{ $points[count($points) - 1]['label'] }}</span>
                        </div>
                        <details class="small mt-2">
                            <summary class="text-body-secondary">Show as a table</summary>
                            <div class="table-responsive mt-2">
                                <table class="table table-sm table-keep mb-0">
                                    <thead class="table-light"><tr><th scope="col">{{ $unit }}</th><th scope="col" class="text-end">Visitors</th></tr></thead>
                                    <tbody>
                                        @foreach (array_reverse($points) as $point)
                                            <tr><td>{{ $point['label'] }}</td><td class="text-end">{{ number_format($point['visitors']) }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="row g-3">
        @foreach ($lists as [$title, $icon, $items, $unit])
            @php $largest = max(1, 0, ...array_column($items, 'value')); @endphp
            <div class="col-12 col-md-6 col-xxl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                            <h3 class="h6 fw-bold mb-0"><i class="bi bi-{{ $icon }} text-primary me-2"></i>{{ $title }}</h3>
                            <span class="small text-body-secondary">{{ $unit }}</span>
                        </div>
                        @forelse ($items as $item)
                            <div class="{{ $loop->last ? '' : 'mb-2' }}">
                                <div class="d-flex justify-content-between gap-3 small">
                                    <span class="text-truncate" title="{{ $item['label'] }}">{{ $item['label'] }}</span>
                                    <span class="fw-semibold">{{ number_format($item['value']) }}</span>
                                </div>
                                <svg width="100%" height="6" class="d-block text-primary" aria-hidden="true">
                                    <rect width="100%" height="6" rx="3" fill="currentColor" fill-opacity=".1" />
                                    <rect width="{{ round($item['value'] / $largest * 100, 2) }}%" height="6" rx="3" fill="currentColor" />
                                </svg>
                            </div>
                        @empty
                            <p class="small text-body-secondary mb-0">No visits recorded yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="small text-body-secondary mt-2 mb-0">Lists cover the last 30 days. Updated {{ $report['updated_at'] }} IST. Visitors who block Google Analytics are not counted.</p>
@endif
