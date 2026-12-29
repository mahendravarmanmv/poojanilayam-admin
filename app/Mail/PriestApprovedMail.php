<?php

namespace App\Mail;

use App\Models\PriestPageLink;
use App\Models\PujariProfile;
use App\Models\SystemSetting;
use App\Support\Rupees;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * "Your profile is live" for a priest the team just approved, with the link to their page.
 * Same look as the website's emails (website repo: resources/views/emails).
 */
class PriestApprovedMail extends Mailable
{
    /** Shown while the admin's Contact Details are empty; the website uses the same ones. */
    private const SUPPORT = ['email' => 'info@poojago.com', 'phone' => '8317542553'];

    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function __construct(public PujariProfile $priest)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->support()['email'], 'Pooja Go Support')],
            subject: 'Congratulations! Your priest profile is live on Pooja Go',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.priests.approved', text: 'emails.priests.approved-text', with: [
            'name' => $this->priest->display_name,
            'home' => $this->home(),
            'pageUrl' => $this->pageUrl(),
            'details' => array_filter([
                'City or area' => $this->priest->location,
                'Poojas and prices' => $this->priest->services()->with('packages')->where('is_active', true)->orderBy('sort_order')->get()
                    ->map(fn ($service) => $service->service_name . ': ' . $service->offers()->map(fn ($package) => ($service->packages->isEmpty() ? '' : $package->title . ' ') . Rupees::full($package->payable()))->implode(', ') . ', ' . $service->duration_minutes . ' minutes')
                    ->implode("\n"),
                'Open for booking' => $this->times(),
            ]),
            'support' => $this->support(),
        ]);
    }

    private function home(): string
    {
        return rtrim((string) config('store.frontend_url'), '/');
    }

    /** The short personal page (poojago.com/karthiksharma), else the usual priest page. */
    private function pageUrl(): string
    {
        return $this->home() . '/' . (PriestPageLink::handleFor($this->priest) ?? 'priests/' . $this->priest->public_slug);
    }

    /** "Every day: 6:00 AM to 8:00 PM", or one line for each set of days with the same hours. */
    private function times(): string
    {
        return $this->priest->availabilities()
            ->where('availability_type', 'recurring')->where('status', 'available')->whereNotNull('day_of_week')
            ->orderBy('day_of_week')->orderBy('start_time')->get()
            ->groupBy(fn ($slot) => Carbon::parse($slot->start_time)->format('g:i A') . ' to ' . Carbon::parse($slot->end_time)->format('g:i A'))
            ->map(function ($slots, $hours) {
                $days = $slots->pluck('day_of_week')->unique();

                return ($days->count() === 7 ? 'Every day' : $days->map(fn ($day) => self::DAYS[$day])->implode(', ')) . ': ' . $hours;
            })
            ->implode("\n");
    }

    /** @return array{email: string, phone: string} from the admin's Contact Details page */
    private function support(): array
    {
        return once(fn () => SystemSetting::query()->where('group', 'contact')->where('is_public', true)->where('is_active', true)
            ->whereIn('key', ['email', 'phone'])->pluck('value', 'key')
            ->map(fn ($value) => trim((string) $value))->filter()->all() + self::SUPPORT);
    }
}
