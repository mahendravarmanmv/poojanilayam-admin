<?php

namespace App\Services\Admin;

use App\Mail\BookingNoticeMail;
use App\Models\Booking;
use App\Models\PriestBooking;
use App\Models\PujariProfile;
use App\Services\Meetings\BookingMeetings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails priests and devotees about what the team changes in the admin panel, and says in words
 * who still needs a call. Call it after everything is saved: a mail problem never undoes a change.
 */
class BookingEmails
{
    /** @var array<int, string> who was emailed */
    private array $sent = [];

    /** @var array<int, string> who was not, and why */
    private array $call = [];

    /** @var ?array{url: ?string, when: string} the booking's Google Meet link, see BookingMeetings::details() */
    private ?array $meet = null;

    private bool $newLink = false;

    /**
     * A priest was assigned by hand. Nothing is sent when the same priest is saved again.
     *
     * @return array{success: string, error: ?string}
     */
    public static function priestAssigned(Booking $booking, ?int $oldPriestId, int $newPriestId): array
    {
        $emails = new self;
        if ($oldPriestId === $newPriestId || ! self::isAhead($booking)) {
            return $emails->result();
        }

        $emails->meet = BookingMeetings::details($booking);
        $new = PujariProfile::query()->with('user')->findOrFail($newPriestId);
        $old = $oldPriestId ? PujariProfile::query()->with('user')->find($oldPriestId) : null;

        $emails->newLink = $old !== null;

        $emails->toPriest(BookingNoticeMail::PRIEST_NEW, $booking, $new);
        if ($old) {
            $emails->toPriest(BookingNoticeMail::PRIEST_MOVED, $booking, $old);
        }
        $emails->toDevotee(new BookingNoticeMail(BookingNoticeMail::DEVOTEE_PRIEST, $booking, $new, $old !== null));

        return $emails->result();
    }

    /**
     * The team cancelled a booking, or confirmed it (again).
     *
     * @param  ?PujariProfile  $priest  the priest to tell, if any
     * @param  bool  $tellDevotee  false when they never finished booking, or nothing changes for them
     * @param  ?string  $reason  why it was cancelled, for the devotee only
     * @param  bool  $firstConfirmed  confirmed by the team for the first time: with Google Meet connected
     *                                the devotee hears too, because they need the link
     * @return array{success: string, error: ?string}
     */
    public static function statusChanged(Booking|PriestBooking $booking, ?PujariProfile $priest, bool $cancelled, bool $tellDevotee, ?string $reason = null, bool $firstConfirmed = false): array
    {
        $emails = new self;
        if (! self::isAhead($booking)) {
            return $emails->result();
        }

        $emails->meet = $cancelled ? null : BookingMeetings::details($booking);
        $emails->newLink = $tellDevotee; // on again after it was cancelled
        if ($priest) {
            $emails->toPriest($cancelled ? BookingNoticeMail::PRIEST_CANCELLED : BookingNoticeMail::PRIEST_NEW, $booking, $priest);
        }
        if ($tellDevotee) {
            $emails->toDevotee(new BookingNoticeMail($cancelled ? BookingNoticeMail::DEVOTEE_CANCELLED : BookingNoticeMail::DEVOTEE_RESTORED, $booking, why: $cancelled ? $reason : null));
        } elseif ($firstConfirmed && $emails->meet) {
            $emails->toDevotee(new BookingNoticeMail(BookingNoticeMail::DEVOTEE_CONFIRMED, $booking));
        }

        return $emails->result();
    }

    /**
     * The team pressed the button on a booking: the link to the customer and the priest.
     *
     * @param  array{url: ?string, when: string}  $meet
     * @return array{success: string, error: ?string}
     */
    public static function meetingLink(Booking|PriestBooking $booking, array $meet): array
    {
        $emails = new self;
        $emails->meet = $meet;
        $priestId = BookingMeetings::priestId($booking);

        if ($priestId && ($priest = PujariProfile::query()->with('user')->find($priestId))) {
            $emails->toPriest(BookingNoticeMail::PRIEST_LINK, $booking, $priest);
        }
        $emails->toDevotee(new BookingNoticeMail(BookingNoticeMail::DEVOTEE_LINK, $booking));

        return $emails->result();
    }

    /** Nobody needs an email about a pooja whose time has passed. */
    private static function isAhead(Booking|PriestBooking $booking): bool
    {
        return $booking->booking_date
            && Carbon::parse($booking->booking_date->toDateString() . ' ' . ($booking->start_time ?: '23:59:59'), 'Asia/Kolkata')->isFuture();
    }

    private function toPriest(string $kind, Booking|PriestBooking $booking, PujariProfile $priest): void
    {
        $this->deliver($priest->display_name, $priest->user?->email, $priest->user?->mobile, new BookingNoticeMail($kind, $booking, $priest));
    }

    private function toDevotee(BookingNoticeMail $mail): void
    {
        $b = $mail->booking;
        [$email, $phone] = $b instanceof PriestBooking
            ? [$b->email, $b->mobile]
            : [$b->customerProfile?->user?->email ?: $b->devotee_email, $b->devotee_phone ?: $b->customerProfile?->user?->mobile];

        $this->deliver('the customer', $email, $phone, $mail);
    }

    private function deliver(string $who, ?string $email, ?string $phone, BookingNoticeMail $mail): void
    {
        $email = trim((string) $email);
        // Only those who take part get the link, never a priest who was replaced.
        $mail->meet = in_array($mail->kind, BookingNoticeMail::WITH_LINK, true) ? $this->meet : null;
        $mail->newLink = $this->newLink;
        $who .= filled($phone) ? ' (' . $phone . ')' : '';

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->call[] = $who . ' has no email saved';

            return;
        }

        // The "log" mailer only writes to a file: nothing would reach them.
        if (config('mail.default') === 'log') {
            $this->call[] = $who . ' was not emailed, because the admin\'s mail settings are not filled in yet';

            return;
        }

        try {
            Mail::to($email)->send($mail);
            $this->sent[] = $who;
            BookingMeetings::emailed($mail->booking, $mail->priest && ! $mail->toDevotee() ? 'priest' : 'customer', $mail->meet['url'] ?? null);
        } catch (\Throwable $e) {
            Log::warning('Booking email could not be sent.', [
                'kind' => $mail->kind,
                'booking' => $mail->booking->booking_number ?? $mail->booking->booking_id,
                'error' => class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 300),
            ]);
            $this->call[] = 'the email to ' . $who . ' could not be sent';
        }
    }

    /** @return array{success: string, error: ?string} words to add to the page's messages */
    private function result(): array
    {
        return [
            'success' => $this->sent ? ' Emailed: ' . implode(', ', $this->sent) . '.' : '',
            'error' => $this->call ? 'Please call to tell them: ' . implode('; ', $this->call) . '.' : null,
        ];
    }
}
