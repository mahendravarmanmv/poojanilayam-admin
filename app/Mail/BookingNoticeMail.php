<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\PriestBooking;
use App\Models\PujariProfile;
use App\Models\SystemSetting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * Emails about a booking the team changed here: to the priest (new, moved to someone else,
 * cancelled) and to the devotee (who will perform it, cancelled, on again). The website sends
 * the same priest emails for bookings paid online (website repo: App\Mail\PriestBookingNoticeMail).
 *
 * A priest gets the devotee's name, phone and sankalpam details, as the privacy policy says.
 * Never the address (poojas are online), the amount paid or the devotee's email.
 */
class BookingNoticeMail extends Mailable
{
    public const PRIEST_NEW = 'priest_new';

    public const PRIEST_MOVED = 'priest_moved';

    public const PRIEST_CANCELLED = 'priest_cancelled';

    public const DEVOTEE_PRIEST = 'devotee_priest';

    public const DEVOTEE_CANCELLED = 'devotee_cancelled';

    public const DEVOTEE_RESTORED = 'devotee_restored';

    public const DEVOTEE_CONFIRMED = 'devotee_confirmed';

    public const DEVOTEE_LINK = 'devotee_link';

    public const PRIEST_LINK = 'priest_link';

    private const TO_DEVOTEE = [self::DEVOTEE_PRIEST, self::DEVOTEE_CANCELLED, self::DEVOTEE_RESTORED, self::DEVOTEE_CONFIRMED, self::DEVOTEE_LINK];

    /** Emails that say how to join on Google Meet. */
    public const WITH_LINK = [self::PRIEST_NEW, self::PRIEST_LINK, self::DEVOTEE_PRIEST, self::DEVOTEE_RESTORED, self::DEVOTEE_CONFIRMED, self::DEVOTEE_LINK];

    /** @var ?array{url: ?string, when: string} set by App\Services\Admin\BookingEmails for the WITH_LINK kinds */
    public ?array $meet = null;

    /** They had another link before, which no longer opens this pooja. */
    public bool $newLink = false;

    /** Shown while the admin's Contact Details are empty; the website uses the same ones. */
    private const SUPPORT = ['email' => 'info@poojago.com', 'phone' => '8317542553'];

    /**
     * @param  ?PujariProfile  $priest  needed for the priest kinds and "devotee priest"
     * @param  bool  $changed  for the devotee: another priest was assigned before
     * @param  ?string  $why  for the devotee: why the team cancelled; My Bookings shows the same words
     */
    public function __construct(public string $kind, public Booking|PriestBooking $booking, public ?PujariProfile $priest = null, public bool $changed = false, public ?string $why = null)
    {
    }

    public function toDevotee(): bool
    {
        return in_array($this->kind, self::TO_DEVOTEE, true);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->support()['email'], 'Pooja Go Support')],
            subject: match ($this->kind) {
                self::PRIEST_NEW => 'New booking for you: ',
                self::PRIEST_MOVED => 'You are no longer needed for: ',
                self::PRIEST_CANCELLED => 'Booking cancelled: ',
                self::DEVOTEE_CANCELLED => 'Your booking is cancelled: ',
                self::DEVOTEE_RESTORED, self::DEVOTEE_CONFIRMED => 'Your booking is confirmed: ',
                self::DEVOTEE_LINK, self::PRIEST_LINK => 'Your Google Meet link: ',
                default => $this->changed ? 'Your priest has changed: ' : 'Your priest is confirmed: ',
            } . $this->service() . ', ' . $this->startsAt(),
        );
    }

    public function content(): Content
    {
        $what = $this->service() . ' on ' . $this->startsAt();
        $devotee = $this->toDevotee();
        $direct = $this->booking instanceof PriestBooking;
        $reference = $direct ? $this->booking->booking_number : $this->booking->booking_id;
        $rows = $this->rows();
        $paid = $this->kind === self::DEVOTEE_CANCELLED ? $this->paid() : 0.0;
        [$eyebrow, $tone, $intro, $note] = match ($this->kind) {
            self::PRIEST_NEW => ['New booking', 'success', 'You have a new booking: ' . $what . '. Please keep this time free.',
                'Not available at this time? Please reply to this email or call us as soon as possible, so that we can arrange another priest. Use the devotee\'s details only for this pooja.'],
            self::PRIEST_MOVED => ['Booking changed', 'info', 'Another priest will now perform the ' . $what . '. You do not need to do anything, and your time is free again.', null],
            self::PRIEST_CANCELLED => ['Booking cancelled', 'alert', 'The ' . $what . ' is cancelled. You do not need to do anything, and your time is free again.', null],
            self::DEVOTEE_CANCELLED => ['Booking cancelled', 'alert', 'Your ' . $what . ' is cancelled.',
                $paid > 0
                    ? 'If you asked us to cancel, any refund due under our Cancellation & Refund Policy goes to the account you paid from. If we had to cancel, you can choose a full refund or a new date at no extra cost: reply to this email or call us. A refund usually reaches you 5 to 7 working days after it is issued.'
                    : 'Did not expect this, or would you like a new date? Reply to this email or call us.'],
            self::DEVOTEE_RESTORED => ['Booking confirmed', 'success', 'Your ' . $what . ' is confirmed and will go ahead. If we told you earlier that it was cancelled, please ignore that email.',
                'If you have a question, or this time no longer suits you, reply to this email or call us.'],
            self::DEVOTEE_CONFIRMED => ['Booking confirmed', 'success', 'Your ' . $what . ' is confirmed and will go ahead.',
                'If you have a question, or this time no longer suits you, reply to this email or call us.'],
            self::DEVOTEE_LINK, self::PRIEST_LINK => ['Google Meet link', 'success', 'Here is the link to join ' . $what . '.', null],
            default => [$this->changed ? 'Priest changed' : 'Priest confirmed', 'success',
                $this->priest->display_name . ' will ' . ($this->changed ? 'now ' : '') . 'perform your ' . $what . '. The date, time and price of your booking stay the same.',
                'My Bookings always shows who will perform your pooja. If you have a question, reply to this email or call us.'],
        };

        return new Content(view: 'emails.bookings.notice', text: 'emails.bookings.notice-text', with: [
            'home' => rtrim((string) config('store.frontend_url'), '/'),
            'name' => $devotee ? (($direct ? trim($this->booking->first_name . ' ' . $this->booking->last_name) : $this->booking->devotee_name) ?: 'Devotee') : $this->priest->display_name,
            'eyebrow' => $eyebrow,
            'tone' => $tone,
            'intro' => $intro,
            'note' => $note,
            'meet' => $this->meet,
            'newLink' => $this->newLink,
            'familyTip' => $devotee,
            'sections' => array_filter(array_map(fn ($section) => array_filter($section, fn ($value) => filled($value)), match ($this->kind) {
                self::PRIEST_NEW => ['Booking details' => $rows, 'Sankalpam' => $this->sankalpam()],
                self::DEVOTEE_PRIEST => ['Booking details' => ['Priest' => $this->priest->display_name . ($this->priest->experience_years ? "\n" . $this->priest->experience_years . ' years of experience' : '')]
                    + array_slice($rows, 0, 3) + ['Your address' => $this->address()]],
                self::DEVOTEE_CANCELLED => ['Booking details' => array_slice($rows, 0, 3) + ['Reason' => $this->why, 'Amount paid' => $paid > 0 ? '₹' . number_format($paid, 2) : null]],
                self::DEVOTEE_RESTORED, self::DEVOTEE_CONFIRMED => ['Booking details' => array_slice($rows, 0, 3) + ['Your address' => $this->address()]],
                default => ['Booking details' => array_slice($rows, 0, 4)],
            })),
            // A priest booking made without signing in has no page in My Bookings.
            'button' => $devotee && $reference && (! $direct || $this->booking->user_id)
                ? ['View my booking', rtrim((string) config('store.frontend_url'), '/') . '/dashboard/bookings/' . ($direct ? 'priest' : 'pooja') . '/' . rawurlencode($reference)] : null,
            'reason' => $devotee ? 'You are receiving this email because you booked ' . ($direct ? 'a priest' : 'a pooja') . ' on Pooja Go.' : 'You are receiving this email because you are a priest with Pooja Go.',
            'support' => $this->support(),
        ]);
    }

    /** What the devotee paid online and has not got back yet. */
    private function paid(): float
    {
        return (float) $this->booking->payments()->where('payment_status', 'paid')->sum('amount');
    }

    private function service(): string
    {
        return (string) (($this->booking instanceof PriestBooking
            ? $this->booking->service_name
            : ($this->booking->pooja?->name ?: $this->booking->templePooja?->pooja?->name)) ?: 'Pooja');
    }

    /** "Sat, 20 Dec 2026, 6:30 AM IST"; booking dates and times are saved in Indian time. */
    private function startsAt(): string
    {
        return $this->booking->booking_date->format('D, j M Y')
            . ($this->booking->start_time ? ', ' . Carbon::parse($this->booking->start_time)->format('g:i A') . ' IST' : '');
    }

    /** @return array<string, ?string> the first four rows are enough to recognise a booking */
    private function rows(): array
    {
        $b = $this->booking;
        $direct = $b instanceof PriestBooking;
        $minutes = $direct ? $b->duration_minutes : $b->pooja?->duration_minutes;

        return [
            'Booking number' => $direct ? $b->booking_number : $b->booking_id,
            'Pooja' => $this->service(),
            'Date & time' => $this->startsAt(),
            'Devotee' => $direct ? trim($b->first_name . ' ' . $b->last_name) : $b->devotee_name,
            'Duration' => $minutes ? $minutes . ' minutes' : null,
            'Devotee mobile' => $direct ? $b->mobile : $b->devotee_phone,
        ] + ($direct ? [] : [
            'Temple' => $b->templePooja?->temple?->name,
            'Package' => $b->package_name ? $b->package_name . ($b->package_includes_samagri ? ' (samagri included)' : ' (samagri not included)') : null,
            'Add-ons' => $b->extras->map(fn ($extra) => $extra->name . ((int) $extra->quantity > 1 ? ' x ' . $extra->quantity : ''))->implode("\n"),
        ]);
    }

    private function address(): string
    {
        $b = $this->booking;
        $lines = $b instanceof PriestBooking
            ? [$b->address, trim($b->city . ', ' . $b->state . ' ' . $b->pincode, ', ')]
            : ($b->address ? [$b->address->recipient_name, $b->address->address_line_1, $b->address->address_line_2, $b->address->landmark,
                trim($b->address->city . ', ' . $b->address->state . ' ' . $b->address->postal_code, ', '), $b->address->phone] : []);

        return collect($lines)->filter(fn ($line) => filled($line))->implode("\n");
    }

    /** @return array<string, ?string> */
    private function sankalpam(): array
    {
        if ($this->booking instanceof PriestBooking) {
            return array_filter(['Names, gotram and nakshatram' => $this->booking->sankalpam]);
        }

        $s = $this->booking instanceof Booking ? $this->booking->sankalpam : null;

        return $s ? [
            'Gotram' => $s->gotram,
            'Nakshatram' => $s->nakshatram,
            'Family members' => $s->members->sortBy('sort_order')->map(fn ($m) => $m->name . ($m->relationship ? ' (' . $m->relationship . ')' : ''))->implode("\n"),
            'Purpose' => collect([$s->purpose_type ? ucfirst(str_replace('_', ' ', $s->purpose_type)) : null, $s->purpose_details])->filter()->implode("\n"),
            'Language' => $s->language?->name,
            'Special requests' => $s->special_instructions,
        ] : [];
    }

    /** @return array{email: string, phone: string} from the admin's Contact Details page */
    private function support(): array
    {
        return once(fn () => SystemSetting::query()->where('group', 'contact')->where('is_public', true)->where('is_active', true)
            ->whereIn('key', ['email', 'phone'])->pluck('value', 'key')
            ->map(fn ($value) => trim((string) $value))->filter()->all() + self::SUPPORT);
    }
}
