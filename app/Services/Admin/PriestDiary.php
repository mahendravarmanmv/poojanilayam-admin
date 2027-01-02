<?php

namespace App\Services\Admin;

use App\Models\Booking;
use App\Models\BookingAssignment;
use App\Models\PujariProfile;
use App\Services\Priests\PriestPoojas;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Which priests already have something at the time of a pooja booking: another pooja, or a
 * booking made with the priest directly. The website uses the same rules (PoojaPriests).
 */
class PriestDiary
{
    /** @return array<int, int> priest ids */
    public static function busyDuring(Booking $booking): array
    {
        if (! $booking->booking_date || ! $booking->start_time || ! $booking->end_time) {
            return [];
        }

        $date = $booking->booking_date->toDateString();
        $start = Carbon::parse($booking->start_time)->format('H:i:s');
        // Each priest would be busy for the time they take themselves.
        $ends = ! $booking->pooja ? collect() : PujariProfile::query()->where('is_active', true)->with('services')->get()
            ->mapWithKeys(fn (PujariProfile $priest) => [$priest->id => self::endOf($start, (string) $booking->end_time, PriestPoojas::minutes($booking->pooja, $priest))]);
        $slotEnd = self::endOf($start, (string) $booking->end_time, null);
        $last = max($slotEnd, (string) $ends->max());
        $clash = fn ($row) => Carbon::parse($row->start_time)->format('H:i:s') < ($ends[$row->pujari_profile_id] ?? $slotEnd);

        $poojas = DB::table('bookings as b')
            ->join('booking_assignments as a', fn ($join) => $join->on('a.booking_id', '=', 'b.id')->where('a.is_primary', true))
            ->leftJoin('poojas as p', 'p.id', '=', 'b.pooja_id')
            ->whereNull('b.deleted_at')
            ->where('b.id', '!=', $booking->id)
            ->where('b.booking_date', $date)
            ->where('b.start_time', '<', $last)
            ->where(fn ($query) => $query
                ->where(fn ($paid) => $paid
                    ->whereIn('b.status', Booking::SLOT_STATUSES)
                    ->where('a.status', '!=', BookingAssignment::REQUESTED))
                // Picked by a devotee who is paying right now.
                ->orWhere(fn ($unpaid) => $unpaid
                    ->where('b.status', 'pending_payment')
                    ->whereExists(fn ($lock) => $lock->selectRaw('1')->from('booking_slot_locks as l')
                        ->whereColumn('l.booking_id', 'b.id')
                        ->whereNull('l.released_at')
                        ->where(fn ($open) => $open->whereNull('l.expires_at')->orWhere('l.expires_at', '>', now())))))
            ->get(['a.pujari_profile_id', 'b.start_time', 'b.end_time', Booking::minutesColumn()])
            ->filter(fn ($row) => self::endOf($row->start_time, $row->end_time, $row->duration_minutes) > $start)
            ->filter($clash)
            ->pluck('pujari_profile_id');

        $direct = DB::table('priest_bookings')
            ->where('booking_date', $date)
            ->where('start_time', '<', $last)
            ->where('end_time', '>', $start)
            ->where(fn ($query) => $query
                ->whereIn('booking_status', ['confirmed', 'payment_review', 'completed'])
                ->orWhere(fn ($pending) => $pending->where('booking_status', 'pending_payment')->where('payment_expires_at', '>', now())))
            ->get(['pujari_profile_id', 'start_time'])
            ->filter($clash)
            ->pluck('pujari_profile_id');

        return $poojas->concat($direct)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** A slot can be set shorter than the pooja takes; the priest is busy until the pooja is over. */
    private static function endOf(string $start, string $end, ?int $minutes): string
    {
        $from = Carbon::parse($start);
        $over = $from->copy()->addMinutes((int) $minutes);

        return max(Carbon::parse($end)->format('H:i:s'), $over->isSameDay($from) ? $over->format('H:i:s') : '23:59:59');
    }
}
