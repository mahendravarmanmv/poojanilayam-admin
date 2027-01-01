<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingMeeting;
use App\Models\PriestBooking;
use App\Services\Admin\BookingEmails;
use App\Services\Meetings\BookingMeetings;
use App\Services\Meetings\GoogleMeet;
use App\Services\Meetings\GoogleMeetException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Settings, Google Meet: connects the Google account that makes the links for paid bookings, and
 * the "create or resend" button on a booking.
 */
class AdminGoogleMeetController extends Controller
{
    private const STATE = 'google_meet_state';

    public function __construct(private readonly GoogleMeet $google)
    {
    }

    public function show(): View
    {
        return view('admin.google-meet.show', [
            'configured' => GoogleMeet::configured(),
            'tablesExist' => GoogleMeet::tablesExist(),
            'connection' => GoogleMeet::connection(),
            'callbackUrl' => route('admin.google-meet.callback'),
        ]);
    }

    /** Sends the admin to Google to choose the account. */
    public function connect(Request $request): RedirectResponse
    {
        if (! GoogleMeet::configured() || ! GoogleMeet::tablesExist()) {
            return $this->back('error', 'Google Meet is not set up yet. Please follow the steps on this page first.');
        }

        $state = Str::random(40);
        $request->session()->put(self::STATE, ['value' => $state, 'admin' => $request->user()->id, 'until' => now()->addMinutes(15)->getTimestamp()]);

        return redirect()->away($this->google->connectUrl(route('admin.google-meet.callback'), $state));
    }

    /** Google sends the admin back here. Nothing is saved unless the lasting Meet permission came with it. */
    public function callback(Request $request): RedirectResponse
    {
        $saved = $request->session()->pull(self::STATE);
        $state = $request->query('state');

        if (! is_array($saved) || ! is_string($state) || ! hash_equals($saved['value'], $state) || $saved['admin'] !== $request->user()->id || $saved['until'] < now()->getTimestamp()) {
            return $this->back('error', 'This connection request is no longer valid. Nothing was changed. Please press Connect again.');
        }
        if ($request->query('error') !== null || ! is_string($request->query('code'))) {
            return $this->back('error', 'Google Meet was not connected, because access was not allowed on Google\'s page. Nothing was changed.');
        }

        try {
            $connection = $this->google->connect($request->query('code'), route('admin.google-meet.callback'), $request->user()->id);
            // Bookings that were waiting get their link at the website's next check.
            BookingMeeting::query()->where('status', BookingMeeting::PENDING)->whereNotNull('next_attempt_at')->whereNull('claim_token')->update(['next_attempt_at' => now()]);
        } catch (GoogleMeetException $e) {
            return $this->back('error', GoogleMeet::explain($e->reason) . ' Nothing was changed.');
        } catch (Throwable $e) {
            Log::warning('Google Meet could not be connected.', ['error' => class_basename($e), 'code' => (string) $e->getCode()]);

            return $this->back('error', 'The Google account could not be saved. Please try again.');
        }

        return $this->back('success', 'Google Meet is connected as ' . $connection->account_email . '. Press "Create a test link" to check it.');
    }

    public function disconnect(): RedirectResponse
    {
        $revoked = GoogleMeet::whenTablesExist(fn () => $this->google->disconnect());

        return $this->back('success', 'Google Meet is disconnected. New bookings get no link until you connect again. Links already sent keep working.'
            . ($revoked === false ? ' Google did not confirm it, so please also remove the access on the Google account page, under Security, third-party connections.' : ''));
    }

    /** Makes a link that belongs to no booking. It is shown once and not saved. */
    public function test(): RedirectResponse
    {
        try {
            return $this->back('success', 'Google Meet works. The test link is below.')->with('test_link', $this->google->createSpace()['uri']);
        } catch (GoogleMeetException $e) {
            return $this->back('error', GoogleMeet::explain($e->reason));
        }
    }

    public function poojaLink(Booking $booking, BookingMeetings $meetings): RedirectResponse
    {
        return $this->link($booking, $meetings, route('admin.bookings.show', $booking));
    }

    public function priestLink(PriestBooking $priestBooking, BookingMeetings $meetings): RedirectResponse
    {
        return $this->link($priestBooking, $meetings, route('admin.priest-bookings.show', $priestBooking));
    }

    /** Makes the link of a confirmed booking if it has none, then emails it to the customer and the priest. */
    private function link(Booking|PriestBooking $booking, BookingMeetings $meetings, string $page): RedirectResponse
    {
        $meeting = $meetings->sync($booking, now: true);
        $meet = BookingMeetings::details($booking);

        if (! $meet || ! $meet['url']) {
            return redirect()->to($page)->with('error', $meeting
                ? 'The link could not be made yet. ' . (GoogleMeet::explain($meeting->last_error) ?? 'Please try again in two minutes.')
                : 'A link can be made only for a confirmed online booking that has not started, while Google Meet is connected.');
        }

        $emails = BookingEmails::meetingLink($booking, $meet);

        return redirect()->to($page)->with('success', 'The Google Meet link is ready.' . $emails['success'])->with('error', $emails['error']);
    }

    private function back(string $kind, string $message): RedirectResponse
    {
        return redirect()->route('admin.google-meet.show')->with($kind, $message);
    }
}
