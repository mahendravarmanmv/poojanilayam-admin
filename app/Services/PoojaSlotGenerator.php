<?php

namespace App\Services;

use App\Models\TemplePoojaSchedule;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Makes the bookable time slots of the pooja schedules. Weekly schedules get slots for the next
 * 90 days; topUp() keeps adding days as time passes, so weekly poojas never run out of dates.
 */
class PoojaSlotGenerator
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const DAYS_AHEAD = 90;

    /** @return array<int, string> the coming dates (Y-m-d) that fall on this weekday (0 = Sunday) */
    public function recurringDates(int $dayOfWeek, ?Carbon $after = null): array
    {
        $today = Carbon::today(self::TIMEZONE);
        $end = $today->copy()->addDays(self::DAYS_AHEAD - 1);
        $start = $after && $after->gte($today) ? $after->copy()->addDay() : $today;

        return $start->gt($end) ? [] : collect(CarbonPeriod::create($start, $end))
            ->filter(fn ($date) => $date->dayOfWeek === $dayOfWeek)
            ->map(fn ($date) => $date->toDateString())
            ->values()
            ->all();
    }

    /** Adds the slots of a schedule on these dates; slots that already exist are left as they are. */
    public function generate(TemplePoojaSchedule $schedule, array $dates): int
    {
        $duration = (int) $schedule->slot_duration_minutes;
        if ($duration < 1) {
            return 0;
        }

        $rows = [];

        foreach ($dates as $date) {
            $start = Carbon::parse($date . ' ' . $schedule->start_time, self::TIMEZONE);
            $end = Carbon::parse($date . ' ' . $schedule->end_time, self::TIMEZONE);

            while ($start->copy()->addMinutes($duration)->lessThanOrEqualTo($end)) {
                $slotEnd = $start->copy()->addMinutes($duration);

                $rows[] = [
                    'temple_pooja_schedule_id' => $schedule->id,
                    'slot_date' => $date,
                    'start_time' => $start->format('H:i:s'),
                    'end_time' => $slotEnd->format('H:i:s'),
                    'capacity' => max(1, (int) $schedule->capacity),
                    'booked_count' => 0,
                    'status' => 'available',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $start = $slotEnd;
            }
        }

        $inserted = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $inserted += DB::table('booking_slots')->insertOrIgnore($chunk);
        }

        return $inserted;
    }

    /** Extends every active weekly schedule to the full 90 days. Safe to run on every visit. */
    public function topUp(): int
    {
        // Only schedules with at least one weekly date missing at the end.
        $limit = Carbon::today(self::TIMEZONE)->addDays(self::DAYS_AHEAD - 1 - 7)->toDateString();

        return TemplePoojaSchedule::query()
            ->where('schedule_type', 'recurring')
            ->where('status', 'active')
            ->whereNotNull('pooja_id')
            ->whereNotNull('day_of_week')
            ->withMax('bookingSlots', 'slot_date')
            ->get()
            ->filter(fn ($schedule) => (string) $schedule->booking_slots_max_slot_date <= $limit)
            ->sum(fn ($schedule) => $this->generate($schedule, $this->recurringDates(
                (int) $schedule->day_of_week,
                $schedule->booking_slots_max_slot_date ? Carbon::parse($schedule->booking_slots_max_slot_date, self::TIMEZONE) : null
            )));
    }
}
