<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AstrologyBooking;
use App\Models\AstrologyBookingStatusHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Consultations booked with an astrologer. */
class AdminAstrologyController extends Controller
{
    /** Statuses of the astrology_bookings table. */
    public const STATUSES = [
        'pending_payment' => 'Pending payment', 'confirmed' => 'Confirmed', 'accepted' => 'Accepted', 'rejected' => 'Rejected',
        'rescheduled' => 'Rescheduled', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'failed' => 'Payment failed',
    ];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
        ]);

        $bookings = AstrologyBooking::query()->with(['customerProfile.user:id,name,email', 'astrologer:id,display_name', 'service:id,name'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when(trim((string) ($filters['search'] ?? '')), function ($q, $term) {
                $like = '%' . addcslashes($term, '\\%_') . '%';
                $q->where(fn ($w) => $w->where('booking_id', 'like', $like)
                    ->orWhereHas('customerProfile.user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like))
                    ->orWhereHas('astrologer', fn ($a) => $a->where('display_name', 'like', $like)));
            })
            ->latest('id')->paginate(15)->withQueryString();

        return view('admin.astrology.index', ['bookings' => $bookings, 'statuses' => self::STATUSES]);
    }

    public function show(AstrologyBooking $booking): View
    {
        $booking->load(['customerProfile.user', 'astrologer', 'service', 'consultation', 'statusHistories.changedBy:id,name']);

        return view('admin.astrology.show', ['booking' => $booking, 'statuses' => self::STATUSES]);
    }

    public function updateStatus(Request $request, AstrologyBooking $booking): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'accepted', 'in_progress', 'completed', 'cancelled'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $booking, $data) {
            $booking = AstrologyBooking::query()->lockForUpdate()->findOrFail($booking->id);
            $from = $booking->status;
            $time = ['accepted' => 'accepted_at', 'in_progress' => 'started_at', 'completed' => 'completed_at', 'cancelled' => 'cancelled_at'][$data['status']] ?? null;
            $booking->update(['status' => $data['status']] + ($time ? [$time => now()] : []));

            AstrologyBookingStatusHistory::create([
                'astrology_booking_id' => $booking->id,
                'from_status' => $from,
                'to_status' => $data['status'],
                'changed_by_user_id' => $request->user()->id,
                'source' => 'admin',
                'remarks' => $data['reason'],
                'changed_at' => now(),
            ]);
        });

        return redirect()->route('admin.astrology.show', $booking)->with('success', 'Consultation status updated.');
    }
}
