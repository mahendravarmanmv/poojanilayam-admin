<?php

namespace App\Services\Meetings;

use App\Models\Booking;
use App\Models\BookingMeeting;
use App\Models\PriestBooking;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * One Google Meet link per confirmed booking. Same file in the website and the admin: change both together.
 *
 * sync() is the only way in: call it after a booking is confirmed, gets a priest, is cancelled or
 * is on again (always outside the database transaction). It brings the link in step with the booking
 * and may ask Google once. It never throws: without a link the booking carries on, and the website's
 * scheduled task (App\Services\Meetings\MeetingLinkSender) tries again and emails the link later.
 */
class BookingMeetings
{
    /** Booking states in which people get the link. */
    private const OPEN = ['confirmed', 'assigned'];

    /** Minutes to wait after each failed try. */
    private const GAPS = [2, 5, 15, 30, 60, 120, 240];

    public function __construct(private readonly GoogleMeet $google)
    {
    }

    /** Whether this booking is performed online. When home visits start, they are left out here. */
    public static function needsLink(Booking|PriestBooking $booking): bool
    {
        // "At the temple", "At your home" (see Booking::serviceModeLabel()); every priest booking is online for now.
        return $booking instanceof PriestBooking || ! str_starts_with((string) $booking->serviceModeLabel(), 'At ');
    }

    public static function active(): bool
    {
        return GoogleMeet::connection() !== null;
    }

    /**
     * @param  bool  $now  the team pressed the button: do not wait for the next try, and allow it up to
     *                     3 hours after the start
     */
    public function sync(Booking|PriestBooking $booking, bool $now = false): ?BookingMeeting
    {
        try {
            return GoogleMeet::whenTablesExist(fn () => $this->bringInStep($booking, $now));
        } catch (Throwable $e) {
            self::log('Google Meet link could not be updated.', $booking, $e);

            return null;
        }
    }

    public static function find(Booking|PriestBooking $booking): ?BookingMeeting
    {
        return GoogleMeet::configured()
            ? GoogleMeet::whenTablesExist(fn () => BookingMeeting::query()->where('booking_type', self::type($booking))->where('booking_id', $booking->id)->first())
            : null;
    }

    /**
     * What an email or page may show: null when there is nothing to say about a link, url null while
     * the link is still being made.
     *
     * @return array{url: ?string, when: string}|null
     */
    public static function details(Booking|PriestBooking $booking): ?array
    {
        try {
            $meeting = self::isOpen($booking) && self::needsLink($booking) && self::startsAt($booking)->addHours(12)->isFuture() ? self::find($booking) : null;
            $url = $meeting?->status === BookingMeeting::READY && $meeting->pujari_profile_id === self::priestId($booking) && GoogleMeet::isMeetLink($meeting->meeting_uri)
                ? $meeting->meeting_uri : null;

            return $url || ($meeting && $meeting->status !== BookingMeeting::CANCELLED && self::startsAt($booking)->isFuture() && self::active())
                ? ['url' => $url, 'when' => self::when($booking)] : null;
        } catch (Throwable $e) {
            self::log('Google Meet link could not be read.', $booking, $e);

            return null;
        }
    }

    /**
     * The email with this link has left, so the scheduled task does not send it again.
     *
     * @param  string  $who  customer | priest
     */
    public static function emailed(Booking|PriestBooking $booking, string $who, ?string $url): void
    {
        if ($url === null) {
            return;
        }

        try {
            BookingMeeting::query()->where('booking_type', self::type($booking))->where('booking_id', $booking->id)
                ->where('meeting_uri', $url)->update([$who . '_emailed_at' => now()]);
        } catch (Throwable $e) {
            self::log('Google Meet email could not be recorded.', $booking, $e);
        }
    }

    public static function type(Booking|PriestBooking $booking): string
    {
        return $booking instanceof PriestBooking ? 'priest' : 'pooja';
    }

    public static function isOpen(Booking|PriestBooking $booking): bool
    {
        return in_array(self::status($booking), self::OPEN, true);
    }

    /** Booking dates and times are saved in Indian time. */
    public static function startsAt(Booking|PriestBooking $booking): CarbonInterface
    {
        return Carbon::parse($booking->booking_date->toDateString() . ' ' . ($booking->start_time ?: '23:59:59'), 'Asia/Kolkata');
    }

    /** "Sat, 20 Dec 2026, 6:30 AM IST" */
    public static function when(Booking|PriestBooking $booking): string
    {
        return self::startsAt($booking)->format($booking->start_time ? 'D, j M Y, g:i A \I\S\T' : 'D, j M Y');
    }

    /** The priest who really performs it, not one the devotee has only asked for. */
    public static function priestId(Booking|PriestBooking $booking): ?int
    {
        $id = $booking instanceof PriestBooking
            ? $booking->pujari_profile_id
            : DB::table('booking_assignments')->where('booking_id', $booking->id)->where('is_primary', true)->where('status', '!=', 'requested')->value('pujari_profile_id');

        return $id === null ? null : (int) $id;
    }

    /** Ids and the kind of problem only: a database error's text could hold the link. */
    public static function log(string $message, Booking|PriestBooking $booking, Throwable $e): void
    {
        Log::warning($message, ['type' => self::type($booking), 'booking' => $booking->id, 'error' => class_basename($e), 'code' => $e instanceof GoogleMeetException ? $e->reason : (string) $e->getCode()]);
    }

    private static function status(Booking|PriestBooking $booking): string
    {
        return (string) ($booking instanceof PriestBooking ? $booking->booking_status : $booking->status);
    }

    private function bringInStep(Booking|PriestBooking $booking, bool $now): ?BookingMeeting
    {
        $key = ['booking_type' => self::type($booking), 'booking_id' => $booking->id];

        $meeting = DB::transaction(function () use ($booking, $key, $now) {
            // The newest state of the booking, and nobody changes its link meanwhile.
            $fresh = $booking::query()->whereKey($booking->id)->lockForUpdate()->first();

            if (! $fresh || self::status($fresh) === 'cancelled') {
                BookingMeeting::query()->where($key)->where('status', '!=', BookingMeeting::CANCELLED)
                    ->update(['status' => BookingMeeting::CANCELLED, 'next_attempt_at' => null, 'claim_token' => null]);

                return null;
            }

            if (! self::isOpen($fresh) || ! $fresh->booking_date || ! self::needsLink($fresh) || self::startsAt($fresh)->addHours($now ? 3 : 0)->isPast() || ! self::active()) {
                return null;
            }

            $priestId = self::priestId($fresh);
            BookingMeeting::query()->insertOrIgnore($key + ['pujari_profile_id' => $priestId, 'status' => BookingMeeting::PENDING, 'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $meeting = BookingMeeting::query()->where($key)->lockForUpdate()->firstOrFail();

            if ($meeting->status === BookingMeeting::CANCELLED || ($meeting->pujari_profile_id !== null && $meeting->pujari_profile_id !== $priestId)) {
                // On again after a cancellation, or another priest: the old link must not open this pooja.
                $meeting->update(['status' => BookingMeeting::PENDING, 'pujari_profile_id' => $priestId, 'space_name' => null, 'meeting_uri' => null, 'attempts' => 0,
                    'next_attempt_at' => now(), 'claim_token' => null, 'last_error' => null, 'customer_emailed_at' => null, 'priest_emailed_at' => null]);
            } elseif ($meeting->pujari_profile_id !== $priestId) {
                // The first priest: same link. The website emails it if the caller's own email does not.
                $meeting->update(['pujari_profile_id' => $priestId, 'priest_emailed_at' => null]
                    + ($meeting->status === BookingMeeting::READY ? ['next_attempt_at' => now()->addMinutes(10)] : []));
            }

            return $meeting;
        });

        return $meeting?->status === BookingMeeting::PENDING ? $this->ask($meeting, $booking, $now) : $meeting;
    }

    /** One try, by one request at a time: whoever sets the claim asks Google, everyone else leaves it. */
    private function ask(BookingMeeting $meeting, Booking|PriestBooking $booking, bool $now): BookingMeeting
    {
        $claim = Str::random(32);
        $won = BookingMeeting::query()->whereKey($meeting->id)->where('status', BookingMeeting::PENDING)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now())
                ->when($now, fn ($query) => $query->orWhereNull('claim_token')))
            ->update(['claim_token' => $claim, 'attempts' => DB::raw('attempts + 1'), 'next_attempt_at' => now()->addMinutes(2)]);

        if (! $won) {
            return $meeting->refresh();
        }

        try {
            $space = $this->google->createSpace();
            // The website sends the link itself when the emails of this request do not.
            $result = ['status' => BookingMeeting::READY, 'space_name' => $space['name'], 'meeting_uri' => $space['uri'], 'last_error' => null, 'next_attempt_at' => now()->addMinutes(10)];
        } catch (Throwable $e) {
            self::log('Google Meet link could not be made.', $booking, $e);
            $left = (int) now()->diffInMinutes(self::startsAt($booking));
            $gap = self::GAPS[min(max($meeting->attempts, 0), count(self::GAPS) - 1)];
            $result = ['last_error' => $e instanceof GoogleMeetException ? $e->reason : 'unknown', 'next_attempt_at' => now()->addMinutes(min($gap, max(2, intdiv($left, 2))))];
        }

        // Cancelled or given to another priest while Google was answering: the claim is gone and nothing is saved.
        BookingMeeting::query()->whereKey($meeting->id)->where('claim_token', $claim)->update($result + ['claim_token' => null]);

        return $meeting->refresh();
    }
}
