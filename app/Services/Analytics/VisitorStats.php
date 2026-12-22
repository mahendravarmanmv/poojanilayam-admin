<?php

namespace App\Services\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Visitor numbers for the dashboard. Results are cached, so opening the dashboard
 * rarely calls Google: reports for 10 minutes, "online now" for 1 minute.
 */
class VisitorStats
{
    private const TIMEZONE = 'Asia/Kolkata';
    private const REPORT_FRESH = 600;
    private const REPORT_STALE = 3600; // between 10 and 60 minutes: show the old numbers, refresh after the response
    private const ONLINE_FRESH = 60;
    private const RETRY_AFTER = 60; // seconds to leave Google alone after an error

    public function __construct(private GoogleAnalyticsClient $client)
    {
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    /** @return array<string, mixed>|null null when Google could not be reached */
    public function report(): ?array
    {
        return $this->guarded('report', fn () => Cache::flexible(
            $this->key('report'),
            [self::REPORT_FRESH, self::REPORT_STALE],
            fn () => $this->fetchReport(),
        ));
    }

    /** @return array{now: int, half_hour: int}|null */
    public function online(): ?array
    {
        return $this->guarded('online', fn () => Cache::remember(
            $this->key('online'),
            self::ONLINE_FRESH,
            fn () => $this->fetchOnline(),
        ));
    }

    private function key(string $name): string
    {
        return 'analytics.' . $this->client->propertyId() . '.' . $name;
    }

    private function guarded(string $name, callable $callback): ?array
    {
        $failedKey = $this->key($name . '.failed');

        if (!$this->isConfigured() || Cache::has($failedKey)) {
            return null;
        }

        try {
            return $callback();
        } catch (Throwable $e) {
            report($e);
            Cache::put($failedKey, true, self::RETRY_AFTER);

            return null;
        }
    }

    private function fetchOnline(): array
    {
        $response = $this->client->runRealtimeReport([
            'metrics' => [['name' => 'activeUsers']],
            'minuteRanges' => [
                ['name' => 'now', 'startMinutesAgo' => 4, 'endMinutesAgo' => 0],
                ['name' => 'half_hour', 'startMinutesAgo' => 29, 'endMinutesAgo' => 0],
            ],
        ]);

        // With several ranges Google adds the range name as the last dimension of each row.
        $values = [];
        foreach ($this->rows($response) as $row) {
            $values[end($row['dimensions'])] = $row['metrics'][0];
        }

        return ['now' => $values['now'] ?? 0, 'half_hour' => $values['half_hour'] ?? 0];
    }

    private function fetchReport(): array
    {
        $today = Carbon::now(self::TIMEZONE)->startOfDay();
        $yesterday = $today->copy()->subDay();
        $firstDay = $today->copy()->subDays(29);
        $firstMonth = $today->copy()->startOfMonth()->subMonths(11);

        $range = fn (Carbon $from, Carbon $to, array $name = []) => $name + [
            'startDate' => $from->toDateString(),
            'endDate' => $to->toDateString(),
        ];
        $last30Days = [$range($firstDay, $today)];

        $top = fn (array $dimensions, string $metric, int $limit) => [
            'dimensions' => array_map(fn ($name) => ['name' => $name], $dimensions),
            'metrics' => [['name' => $metric]],
            'dateRanges' => $last30Days,
            'orderBys' => [['metric' => ['metricName' => $metric], 'desc' => true]],
            'limit' => (string) $limit,
        ];

        $trends = $this->client->batchRunReports([
            [
                'metrics' => [['name' => 'activeUsers'], ['name' => 'screenPageViews']],
                'dateRanges' => [
                    $range($today, $today, ['name' => 'today']),
                    $range($yesterday, $yesterday, ['name' => 'yesterday']),
                    $range($today->copy()->subDays(6), $today, ['name' => 'week']),
                    $range($firstDay, $today, ['name' => 'month']),
                ],
            ],
            [
                'dimensions' => [['name' => 'date']],
                'metrics' => [['name' => 'activeUsers']],
                'dateRanges' => $last30Days,
            ],
            [
                'dimensions' => [['name' => 'yearMonth']],
                'metrics' => [['name' => 'activeUsers']],
                'dateRanges' => [$range($firstMonth, $today)],
            ],
        ]);

        $lists = $this->client->batchRunReports([
            $top(['pagePath'], 'screenPageViews', 8),
            $top(['city', 'country'], 'activeUsers', 8),
            $top(['deviceCategory'], 'activeUsers', 5),
            $top(['sessionSource'], 'sessions', 8),
        ]);

        $totals = array_fill_keys(['today', 'yesterday', 'week', 'month'], ['visitors' => 0, 'views' => 0]);
        foreach ($this->rows($trends[0] ?? []) as $row) {
            $totals[end($row['dimensions'])] = ['visitors' => $row['metrics'][0], 'views' => $row['metrics'][1] ?? 0];
        }

        // Google leaves out days and months without visitors: fill them with zero.
        $byDay = $this->pairs($trends[1] ?? []);
        $daily = [];
        for ($day = $firstDay->copy(); $day->lte($today); $day->addDay()) {
            $daily[] = ['label' => $day->format('j M'), 'visitors' => $byDay[$day->format('Ymd')] ?? 0];
        }

        $byMonth = $this->pairs($trends[2] ?? []);
        $monthly = [];
        for ($month = $firstMonth->copy(); $month->lte($today); $month->addMonth()) {
            $monthly[] = ['label' => $month->format('M Y'), 'visitors' => $byMonth[$month->format('Ym')] ?? 0];
        }

        return [
            'totals' => $totals,
            'daily' => $daily,
            'monthly' => $monthly,
            'pages' => $this->breakdown($lists[0] ?? [], fn ($d) => $d[0] === '/' ? 'Home page' : $d[0]),
            'cities' => $this->breakdown($lists[1] ?? [], fn ($d) => $this->cityLabel($d[0], $d[1] ?? '')),
            'devices' => $this->breakdown($lists[2] ?? [], fn ($d) => ucfirst($d[0])),
            'sources' => $this->breakdown($lists[3] ?? [], fn ($d) => match (true) {
                $d[0] === '(direct)' => 'Direct (typed or saved link)',
                !$this->isKnown($d[0]) => 'Unknown',
                default => ucfirst($d[0]),
            }),
            'updated_at' => Carbon::now(self::TIMEZONE)->format('j M, h:i A'),
        ];
    }

    private function cityLabel(string $city, string $country): string
    {
        $label = $this->isKnown($city) ? $city : 'Unknown city';

        return $this->isKnown($country) && $country !== 'India' ? $label . ', ' . $country : $label;
    }

    private function isKnown(string $value): bool
    {
        return !in_array($value, ['', '(not set)', '(data not available)'], true);
    }

    /** @return array<int, array{dimensions: array<int, string>, metrics: array<int, int>}> */
    private function rows(array $report): array
    {
        return array_map(fn (array $row) => [
            'dimensions' => array_map(fn ($cell) => (string) ($cell['value'] ?? ''), $row['dimensionValues'] ?? []),
            'metrics' => array_map(fn ($cell) => (int) ($cell['value'] ?? 0), $row['metricValues'] ?? []),
        ], $report['rows'] ?? []);
    }

    /** @return array<string, int> first dimension => first metric */
    private function pairs(array $report): array
    {
        $pairs = [];
        foreach ($this->rows($report) as $row) {
            $pairs[$row['dimensions'][0]] = $row['metrics'][0];
        }

        return $pairs;
    }

    /** @return array<int, array{label: string, value: int}> */
    private function breakdown(array $report, callable $label): array
    {
        return array_map(fn ($row) => ['label' => $label($row['dimensions']), 'value' => $row['metrics'][0]], $this->rows($report));
    }
}
