<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingAssignment;
use App\Models\BookingStatusHistory;
use App\Models\PujariProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminBookingController extends Controller
{
    /** A priest can be assigned only once the booking is paid or confirmed. */
    private const ASSIGNABLE = ['confirmed', 'assigned', 'in_progress'];

    public function index(Request $request)
    {
        $query = Booking::with([
            'customerProfile.user',
            'pooja',
            'templePooja',
            'payments',
            'assignments.pujariProfile.user',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('type')) {
            $query->where('service_mode', $request->string('type'));
        }

        // Search booking ID, reference ID, pooja, devotee or customer name, mobile and email
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('booking_id', 'like', "%{$search}%")
                    ->orWhere('reference_id', 'like', "%{$search}%")
                    ->orWhere('devotee_name', 'like', "%{$search}%")
                    ->orWhere('devotee_phone', 'like', "%{$search}%")
                    ->orWhere('devotee_email', 'like', "%{$search}%")
                    ->orWhereHas('pooja', fn ($p) => $p->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('customerProfile.user', function ($u) use ($search) {
                        $u->where('name', 'like', "%{$search}%")
                            ->orWhere('mobile', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $bookings = $query->latest()->paginate(15)->withQueryString();
        $statuses = array_keys(Booking::STATUS_LABELS);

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
            ->where('verification_status', 'approved')
            ->where('is_active', true)
            ->orderBy('display_name')
            ->get();

        $currentAssignment = $booking->assignments->sortByDesc('id')->first();
        $statuses = $this->nextStatuses($booking);
        $canAssign = in_array($booking->status, self::ASSIGNABLE, true);

        return view('admin.bookings.show', compact('booking', 'availablePujaris', 'currentAssignment', 'statuses', 'canAssign'));
    }

    public function assignPujari(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'pujari_id' => ['required', Rule::exists('pujari_profiles', 'id')->where('verification_status', 'approved')->where('is_active', true)],
            'notes'     => 'nullable|string|max:1000',
        ], ['pujari_id.exists' => 'Please choose an approved, active priest.']);

        DB::transaction(function () use ($booking, $validated) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $oldStatus = $booking->status;

            if (! in_array($oldStatus, self::ASSIGNABLE, true)) {
                throw ValidationException::withMessages(['pujari_id' => 'A priest can be assigned only to a confirmed booking.']);
            }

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

            if ($oldStatus === 'confirmed') {
                $booking->update(['status' => 'assigned']);
            }

            // The devotee reads this line in My Bookings, so the notes for the priest stay out of it.
            BookingStatusHistory::create([
                'booking_id'         => $booking->id,
                'from_status'        => $oldStatus,
                'to_status'          => $booking->status,
                'changed_by_user_id' => auth()->id(),
                'remarks'            => 'Priest assigned: ' . (PujariProfile::query()->whereKey($validated['pujari_id'])->value('display_name') ?: 'confirmed by our team') . '.',
                'changed_at'         => now(),
            ]);
        });

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Priest assigned successfully.');
    }

    public function updateStatus(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Booking::STATUS_LABELS))],
            'reason' => 'required|string|max:500',
        ]);

        $overbooked = DB::transaction(function () use ($booking, $validated) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $oldStatus = $booking->status;
            $newStatus = $validated['status'];
            $now = now();

            if (! in_array($newStatus, $this->nextStatuses($booking), true)) {
                throw ValidationException::withMessages([
                    'status' => 'A booking that is "' . Booking::statusLabel($oldStatus) . '" cannot be changed to "' . Booking::statusLabel($newStatus) . '".',
                ]);
            }

            $timestamps = match ($newStatus) {
                'confirmed' => ['confirmed_at' => $booking->confirmed_at ?? $now],
                'completed' => ['completed_at' => $now],
                'cancelled' => ['cancelled_at' => $now],
                default => [],
            };

            if ($oldStatus === 'cancelled') {
                $timestamps['cancelled_at'] = null;
            }

            $booking->forceFill(['status' => $newStatus] + $timestamps)->save();
            $overbooked = $this->moveSlotPlace($booking, $oldStatus, $newStatus);

            BookingStatusHistory::create([
                'booking_id'         => $booking->id,
                'from_status'        => $oldStatus,
                'to_status'          => $newStatus,
                'changed_by_user_id' => auth()->id(),
                'remarks'            => $validated['reason'],
                'changed_at'         => $now,
            ]);

            return $overbooked;
        });

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Booking status updated.'
            . ($overbooked ? ' Please note: this time slot was already full, so it now has one booking more than planned.' : ''));
    }

    /** What the booking can be changed to from here. Online payment statuses are set by the website only. */
    private function nextStatuses(Booking $booking): array
    {
        $options = match ($booking->status) {
            'pending_payment', 'payment_failed', 'payment_received_pending_resolution', 'cancelled' => ['confirmed', 'cancelled'],
            default => array_merge(
                ['confirmed'],
                $booking->assignments()->exists() ? ['assigned'] : [],
                ['in_progress', 'completed', 'cancelled'],
            ),
        };

        return array_values(array_diff($options, [$booking->status]));
    }

    /**
     * Keeps the slot's booked places right: a cancelled booking gives its place back, a booking
     * confirmed by hand takes one. Returns true when the slot was already full.
     */
    private function moveSlotPlace(Booking $booking, string $oldStatus, string $newStatus): bool
    {
        // Paid, confirmed or cancelled by hand: the short hold for online payment is over.
        DB::table('booking_slot_locks')->where('booking_id', $booking->id)->whereNull('released_at')->update(['released_at' => now()]);

        $had = in_array($oldStatus, Booking::SLOT_STATUSES, true);
        $has = in_array($newStatus, Booking::SLOT_STATUSES, true);

        if (! $booking->booking_slot_id || $had === $has) {
            return false;
        }

        $slot = DB::table('booking_slots')->where('id', $booking->booking_slot_id)->lockForUpdate()->first();
        if (! $slot) {
            return false;
        }

        $booked = max(0, (int) $slot->booked_count + ($has ? 1 : -1));
        DB::table('booking_slots')->where('id', $slot->id)->update(['booked_count' => $booked, 'updated_at' => now()]);

        return $has && $booked > (int) $slot->capacity;
    }
}
