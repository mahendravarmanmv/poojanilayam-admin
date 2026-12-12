<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingAssignment;
use App\Models\BookingStatusHistory;
use App\Models\PujariProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminBookingController extends Controller
{
    /** Booking statuses an admin can move a pooja booking to. */
    public const STATUSES = ['pending_payment', 'confirmed', 'assigned', 'in_progress', 'completed', 'cancelled'];

    public function index(Request $request)
    {
        $query = Booking::with([
            'customerProfile.user',
            'pooja',
            'templePooja',
            'assignments.pujariProfile.user',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('type')) {
            $query->where('service_mode', $request->string('type'));
        }

        // Search booking ID, reference ID, devotee or customer name and mobile
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('booking_id', 'like', "%{$search}%")
                    ->orWhere('reference_id', 'like', "%{$search}%")
                    ->orWhere('devotee_name', 'like', "%{$search}%")
                    ->orWhere('devotee_phone', 'like', "%{$search}%")
                    ->orWhereHas('customerProfile.user', function ($u) use ($search) {
                        $u->where('name', 'like', "%{$search}%")
                            ->orWhere('mobile', 'like', "%{$search}%");
                    });
            });
        }

        $bookings = $query->latest()->paginate(15)->withQueryString();
        $statuses = self::STATUSES;

        return view('admin.bookings.index', compact('bookings', 'statuses'));
    }

    public function show(Booking $booking)
    {
        $booking->load([
            'customerProfile.user',
            'pooja.category',
            'templePooja',
            'bookingSlot',
            'address',
            'sankalpam.language',
            'sankalpam.members',
            'extras',
            'payments',
            'assignments.pujariProfile.user',
            'statusHistories' => fn ($q) => $q->with('changedByUser')->latest('id'),
        ]);

        $availablePujaris = PujariProfile::with('user')
            ->where('verification_status', 'verified')
            ->orderBy('display_name')
            ->get();

        $currentAssignment = $booking->assignments->sortByDesc('id')->first();
        $statuses = self::STATUSES;

        return view('admin.bookings.show', compact('booking', 'availablePujaris', 'currentAssignment', 'statuses'));
    }

    public function assignPujari(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'pujari_id' => 'required|exists:pujari_profiles,id',
            'notes'     => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($booking, $validated) {
            BookingAssignment::updateOrCreate(
                ['booking_id' => $booking->id, 'is_primary' => true],
                [
                    'pujari_profile_id'   => $validated['pujari_id'],
                    'assigned_by_user_id' => auth()->id(),
                    'assigned_at'         => now(),
                    'status'              => 'assigned',
                    'response_remarks'    => $validated['notes'] ?? null,
                ]
            );

            $oldStatus = $booking->status;

            // Only a paid booking moves to "assigned"; anything later in the lifecycle keeps its status.
            if (in_array($oldStatus, ['confirmed', 'assigned'], true)) {
                $booking->update(['status' => 'assigned']);
            }

            BookingStatusHistory::create([
                'booking_id'         => $booking->id,
                'from_status'        => $oldStatus,
                'to_status'          => $booking->status,
                'changed_by_user_id' => auth()->id(),
                'remarks'            => 'Pujari assigned via admin panel' . (! empty($validated['notes']) ? ': ' . $validated['notes'] : '.'),
                'changed_at'         => now(),
            ]);
        });

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Pujari assigned successfully.');
    }

    public function updateStatus(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'status' => 'required|in:' . implode(',', self::STATUSES),
            'reason' => 'required|string|max:500',
        ]);

        DB::transaction(function () use ($booking, $validated) {
            $oldStatus = $booking->status;
            $now = now();

            $timestamps = match ($validated['status']) {
                'confirmed' => ['confirmed_at' => $booking->confirmed_at ?? $now],
                'completed' => ['completed_at' => $now],
                'cancelled' => ['cancelled_at' => $now],
                default => [],
            };

            $booking->forceFill(['status' => $validated['status']] + $timestamps)->save();

            // A cancelled paid booking gives its muhurtham slot back so devotees can book it again.
            if ($validated['status'] === 'cancelled'
                && in_array($oldStatus, ['confirmed', 'assigned', 'in_progress'], true)
                && $booking->booking_slot_id) {
                DB::table('booking_slots')
                    ->where('id', $booking->booking_slot_id)
                    ->where('booked_count', '>', 0)
                    ->decrement('booked_count');
            }

            BookingStatusHistory::create([
                'booking_id'         => $booking->id,
                'from_status'        => $oldStatus,
                'to_status'          => $validated['status'],
                'changed_by_user_id' => auth()->id(),
                'remarks'            => $validated['reason'],
                'changed_at'         => $now,
            ]);
        });

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Booking status updated.');
    }
}
