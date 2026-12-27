<?php

namespace App\Services\Admin;

use App\Mail\BookingNoticeMail;
use App\Models\Booking;
use App\Models\PriestBooking;
use App\Models\PujariProfile;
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

        $new = PujariProfile::query()->with('user')->findOrFail($newPriestId);
        $old = $oldPriestId ? PujariProfile::query()->with('user')->find($oldPriestId) : null;

        $emails->toPriest(BookingNoticeMail::PRIEST_NEW, $booking, $new);
        if ($old) {
            $emails->toPriest(BookingNoticeMail::PRIEST_MOVED, $booking, $old);
        }
        $emails->deliver('the customer', $booking->customerProfile?->user?->email ?: $booking->devotee_email, $booking->devotee_phone,
            new BookingNoticeMail(BookingNoticeMail::DEVOTEE_PRIEST, $booking, $new, $old !== null));

        return $emails->result();
    }

    /**
     * The team confirmed or cancelled a booking that belongs to this priest.
     *
     * @return array{success: string, error: ?string}
     */
    public static function priestTold(Booking|PriestBooking $booking, ?PujariProfile $priest, bool $cancelled): array
    {
        $emails = new self;
        if ($priest && self::isAhead($booking)) {
            $emails->toPriest($cancelled ? BookingNoticeMail::PRIEST_CANCELLED : BookingNoticeMail::PRIEST_NEW, $booking, $priest);
        }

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

    private function deliver(string $who, ?string $email, ?string $phone, BookingNoticeMail $mail): void
    {
        $email = trim((string) $email);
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
