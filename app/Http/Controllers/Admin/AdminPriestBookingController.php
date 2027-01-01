<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PriestBooking;
use App\Models\PujariProfile;
use App\Services\Admin\BookingEmails;
use App\Services\Meetings\BookingMeetings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminPriestBookingController extends Controller
{
    /**
     * Booking statuses written by the website booking flow.
     */
    public const BOOKING_STATUSES = [
        'pending_payment' => 'Awaiting payment',
        'payment_review' => 'Needs review',
        'confirmed' => 'Confirmed',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'payment_failed' => 'Payment failed',
    ];

    public const PAYMENT_STATUSES = [
        'pending' => 'Pending',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'refunded' => 'Refunded',
    ];

    /**
     * Manual status changes an admin may make: current status => allowed new statuses.
     * "Needs review" bookings are paid but clashed with another booking for the same slot.
     */
    private const TRANSITIONS = [
        'payment_review' => ['confirmed', 'cancelled'],
        'confirmed' => ['completed', 'cancelled'],
    ];

    public function index(Request $request)
    {
        $query = PriestBooking::with(['pujariProfile:id,display_name,slug']);

        if ($request->filled('booking_status') && array_key_exists($request->booking_status, self::BOOKING_STATUSES)) {
            $query->where('booking_status', $request->booking_status);
        }

        if ($request->filled('payment_status') && array_key_exists($request->payment_status, self::PAYMENT_STATUSES)) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->filled('priest')) {
            $query->where('pujari_profile_id', (int) $request->priest);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $fullName = preg_replace('/\s+/', ' ', $search);

            $query->where(function ($q) use ($search, $fullName) {
                $q->where('booking_number', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$fullName}%"])
                    ->orWhereHas('pujariProfile', fn ($priest) => $priest->where('display_name', 'like', "%{$search}%"))
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('service_name', 'like', "%{$search}%");
            });
        }

        $bookings = $query
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $priests = PujariProfile::query()
            ->whereIn('id', PriestBooking::query()->select('pujari_profile_id')->distinct())
            ->orderBy('display_name')
            ->get(['id', 'display_name']);

        return view('admin.priest-bookings.index', [
            'bookings' => $bookings,
            'priests' => $priests,
            'bookingStatuses' => self::BOOKING_STATUSES,
            'paymentStatuses' => self::PAYMENT_STATUSES,
        ]);
    }

    public function show(PriestBooking $priestBooking)
    {
        $priestBooking->load(['payments', 'pujariProfile' => fn ($q) => $q->select('id', 'user_id', 'display_name', 'slug')->with('user:id,email,mobile')]);

        return view('admin.priest-bookings.show', [
            'priestBooking' => $priestBooking,
            'bookingStatuses' => self::BOOKING_STATUSES,
            'nextStatuses' => self::TRANSITIONS[$priestBooking->booking_status] ?? [],
        ]);
    }

    public function updateStatus(Request $request, PriestBooking $priestBooking)
    {
        $allowed = self::TRANSITIONS[$priestBooking->booking_status] ?? [];

        $data = $request->validate([
            'booking_status' => ['required', Rule::in($allowed)],
        ], [
            'booking_status.in' => 'This booking cannot be moved to that status.',
        ]);

        // Only the first of two clicks changes the booking, so nobody is emailed twice.
        $oldStatus = $priestBooking->booking_status;
        $changed = PriestBooking::query()->whereKey($priestBooking->id)->where('booking_status', $oldStatus)->update(['booking_status' => $data['booking_status']]);
        $priestBooking->refresh();

        // The priest was told when it was confirmed, not while it was "needs review".
        $tell = $changed && ($data['booking_status'] === 'confirmed' || ($data['booking_status'] === 'cancelled' && $oldStatus === 'confirmed'));
        // The customer has paid in both cases, so they always hear about a cancelled booking.
        $cancelled = $data['booking_status'] === 'cancelled';
        if ($changed) {
            app(BookingMeetings::class)->sync($priestBooking); // makes its Google Meet link, or stops showing it
        }
        $emails = BookingEmails::statusChanged($priestBooking, $tell ? $priestBooking->pujariProfile()->with('user')->first() : null, $cancelled, $changed && $cancelled,
            firstConfirmed: $changed && $data['booking_status'] === 'confirmed');

        return redirect()
            ->route('admin.priest-bookings.show', $priestBooking)
            ->with('success', 'Booking marked as '.strtolower(self::BOOKING_STATUSES[$data['booking_status']]).'.'.$emails['success'])
            ->with('error', $emails['error']);
    }
}
