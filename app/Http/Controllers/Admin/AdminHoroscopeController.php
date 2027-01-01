<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailyHoroscope;
use App\Models\ZodiacSign;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Daily horoscopes for the website's Astrology page.
 * Admins work one date at a time: a single screen holds all 12 signs for that date.
 */
class AdminHoroscopeController extends Controller
{
    /** Text fields of one sign's entry, besides summary. */
    private const TEXT_FIELDS = ['overview', 'love', 'career', 'finance', 'health', 'family'];

    private const SHORT_FIELDS = ['lucky_number', 'lucky_color', 'lucky_time'];

    /** Horoscope dates are India dates. */
    private const TIMEZONE = 'Asia/Kolkata';

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $month = isset($filters['month'])
            ? Carbon::createFromFormat('!Y-m', $filters['month'], self::TIMEZONE)->startOfMonth()
            : today(self::TIMEZONE)->startOfMonth();

        $signCount = ZodiacSign::query()->active()->count();

        $rows = DailyHoroscope::query()
            ->whereBetween('horoscope_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->selectRaw('horoscope_date, COUNT(*) as total, SUM(CASE WHEN status = \'published\' THEN 1 ELSE 0 END) as published, MAX(updated_at) as last_updated')
            ->groupBy('horoscope_date')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->horoscope_date)->toDateString());

        $days = collect(range(0, $month->daysInMonth - 1))
            ->map(fn (int $i) => $month->copy()->addDays($i))
            ->map(fn (Carbon $day) => [
                'date' => $day,
                'total' => (int) ($rows[$day->toDateString()]->total ?? 0),
                'published' => (int) ($rows[$day->toDateString()]->published ?? 0),
                'last_updated' => isset($rows[$day->toDateString()]) ? Carbon::parse($rows[$day->toDateString()]->last_updated) : null,
            ]);

        $today = today(self::TIMEZONE);
        $ready = DailyHoroscope::query()->published()
            ->whereBetween('horoscope_date', [$today->toDateString(), $today->copy()->addDays(6)->toDateString()])
            ->selectRaw('horoscope_date, COUNT(*) as total')
            ->groupBy('horoscope_date')
            ->get()
            ->mapWithKeys(fn ($row) => [Carbon::parse($row->horoscope_date)->toDateString() => (int) $row->total]);
        $upcomingMissing = collect(range(0, 6))
            ->map(fn (int $i) => today(self::TIMEZONE)->addDays($i))
            ->filter(fn (Carbon $day) => ($ready[$day->toDateString()] ?? 0) < $signCount)
            ->values();

        return view('admin.horoscopes.index', compact('month', 'days', 'signCount', 'upcomingMissing'));
    }

    public function edit(Request $request, string $date): View
    {
        $day = $this->parseDate($date);

        $signs = ZodiacSign::query()->ordered()->get();
        $entries = DailyHoroscope::query()->whereDate('horoscope_date', $day)->get()->keyBy('zodiac_sign_id');

        $copyFrom = null;
        $copied = collect();

        if ($request->filled('copy_from') && $entries->isEmpty()) {
            $copyFrom = $this->parseDate((string) $request->input('copy_from'));
            $copied = DailyHoroscope::query()->whereDate('horoscope_date', $copyFrom)->get()->keyBy('zodiac_sign_id');
        }

        $previousFilled = DailyHoroscope::query()
            ->whereDate('horoscope_date', '<', $day)
            ->max('horoscope_date');

        return view('admin.horoscopes.edit', [
            'day' => $day,
            'signs' => $signs,
            'entries' => $entries,
            'copied' => $copied,
            'copyFrom' => $copyFrom,
            'previousFilled' => $previousFilled ? Carbon::parse($previousFilled) : null,
        ]);
    }

    public function update(Request $request, string $date): RedirectResponse
    {
        $day = $this->parseDate($date);
        $signIds = ZodiacSign::query()->pluck('id')->all();

        $rules = ['entries' => ['required', 'array']];
        $attributes = [];

        foreach (ZodiacSign::query()->get() as $sign) {
            $prefix = "entries.{$sign->id}";
            $label = $sign->english_name;
            $others = collect(array_merge(self::TEXT_FIELDS, self::SHORT_FIELDS, ['rating']))
                ->map(fn ($f) => "{$prefix}.{$f}")->implode(',');

            $rules["{$prefix}.summary"] = ['nullable', 'string', 'max:300', "required_with:{$others}"];
            $rules["{$prefix}.rating"] = ['nullable', 'numeric', 'min:0', 'max:5', 'multiple_of:0.5'];
            $rules["{$prefix}.status"] = ['nullable', Rule::in(['published', 'draft'])];

            foreach (self::TEXT_FIELDS as $field) {
                $rules["{$prefix}.{$field}"] = ['nullable', 'string', 'max:3000'];
            }
            foreach (self::SHORT_FIELDS as $field) {
                $rules["{$prefix}.{$field}"] = ['nullable', 'string', 'max:' . ($field === 'lucky_number' ? 30 : 60)];
            }

            $attributes["{$prefix}.summary"] = "{$label} summary";
            $attributes["{$prefix}.rating"] = "{$label} rating";
        }

        $validated = $request->validate($rules, [
            'entries.*.summary.required_with' => 'Add a short summary for :attribute, or clear that sign\'s other fields.',
        ], $attributes);

        $saved = 0;
        $removed = 0;

        DB::transaction(function () use ($validated, $signIds, $day, &$saved, &$removed) {
            foreach ($validated['entries'] as $signId => $entry) {
                if (! in_array((int) $signId, $signIds, true)) {
                    continue;
                }

                $existing = DailyHoroscope::query()
                    ->where('zodiac_sign_id', $signId)
                    ->whereDate('horoscope_date', $day)
                    ->first();

                $summary = trim((string) ($entry['summary'] ?? ''));

                if ($summary === '') {
                    if ($existing) {
                        $existing->delete();
                        $removed++;
                    }

                    continue;
                }

                $data = [
                    'summary' => $summary,
                    'rating' => isset($entry['rating']) && $entry['rating'] !== '' ? (float) $entry['rating'] : null,
                    'status' => $entry['status'] ?? 'published',
                ];

                foreach (array_merge(self::TEXT_FIELDS, self::SHORT_FIELDS) as $field) {
                    $value = trim((string) ($entry[$field] ?? ''));
                    $data[$field] = $value === '' ? null : $value;
                }

                if ($existing) {
                    $existing->update($data);
                } else {
                    DailyHoroscope::query()->create($data + [
                        'zodiac_sign_id' => (int) $signId,
                        'horoscope_date' => $day->toDateString(),
                    ]);
                }

                $saved++;
            }
        });

        $message = "Saved {$saved} " . ($saved === 1 ? 'sign' : 'signs') . ' for ' . $day->format('d M Y') . '.';
        if ($removed > 0) {
            $message .= " Removed {$removed} cleared " . ($removed === 1 ? 'entry' : 'entries') . '.';
        }

        $next = $request->input('after_save') === 'next'
            ? route('admin.horoscopes.edit', $day->copy()->addDay()->toDateString())
            : route('admin.horoscopes.edit', $day->toDateString());

        return redirect($next)->with('success', $message);
    }

    public function destroy(string $date): RedirectResponse
    {
        $day = $this->parseDate($date);

        $count = DailyHoroscope::query()->whereDate('horoscope_date', $day)->delete();

        return redirect()
            ->route('admin.horoscopes.index', ['month' => $day->format('Y-m')])
            ->with('success', "Deleted {$count} horoscope " . ($count === 1 ? 'entry' : 'entries') . ' for ' . $day->format('d M Y') . '.');
    }

    private function parseDate(string $date): Carbon
    {
        abort_unless(preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) === 1, 404);
        abort_unless(checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]), 404);

        try {
            return Carbon::createFromFormat('!Y-m-d', $date, self::TIMEZONE);
        } catch (\Throwable) {
            abort(404);
        }
    }
}
