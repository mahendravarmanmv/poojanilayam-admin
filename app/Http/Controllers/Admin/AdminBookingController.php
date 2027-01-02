<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingAssignment;
use App\Models\BookingStatusHistory;
use App\Models\Pooja;
use App\Models\PujariProfile;
use App\Services\Admin\BookingEmails;
use App\Services\Admin\PriestDiary;
use App\Services\Meetings\BookingMeetings;
use App\Services\Priests\PriestPoojas;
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
            $query->how((string) $request->string('type'));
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

        // A priest the devotee has only asked for is not assigned yet.
        [$requested, $assigned] = $booking->assignments->sortByDesc('id')->partition(fn ($item) => $item->status === BookingAssignment::REQUESTED);
        $currentAssignment = $assigned->first();
        $requestedPriest = $currentAssignment ? null : $requested->first()?->pujariProfile;
        $busyPriestIds = PriestDiary::busyDuring($booking);
        // Those ticked for this pooja come first; the team may still choose anyone.
        $tickedIds = $booking->pooja && Pooja::priestTicksAvailable() ? $booking->pooja->priests()->pluck('pujari_profiles.id')->all() : [];
        [$performers, $others] = $availablePujaris->partition(fn ($priest) => in_array($priest->id, $tickedIds));
        $priestGroups = $performers->isEmpty() ? ['Approved priests' => $others] : ['Perform this pooja' => $performers, 'Other priests' => $others];
        $statuses = $this->nextStatuses($booking);
        $canAssign = in_array($booking->status, self::ASSIGNABLE, true);

        return view('admin.bookings.show', compact('booking', 'priestGroups', 'currentAssignment', 'requestedPriest', 'busyPriestIds', 'statuses', 'canAssign'));
    }

    public function assignPujari(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'pujari_id' => ['required', Rule::exists('pujari_profiles', 'id')->where('verification_status', 'approved')->where('is_active', true)],
            'notes'     => 'nullable|string|max:1000',
        ], ['pujari_id.exists' => 'Please choose an approved, active priest.']);

        $oldPriestId = null;

        $alsoBooked = DB::transaction(function () use ($booking, $validated, &$oldPriestId) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            // The website locks the same row before it gives this priest another booking.
            PujariProfile::query()->whereKey($validated['pujari_id'])->lockForUpdate()->first(['id']);
            $oldStatus = $booking->status;

            if (! in_array($oldStatus, self::ASSIGNABLE, true)) {
                throw ValidationException::withMessages(['pujari_id' => 'A priest can be assigned only to a confirmed booking.']);
            }

            // Only a priest who was really assigned has been told; one the devotee asked for has not.
            $oldPriestId = $booking->assignments()->where('is_primary', true)->where('status', '!=', BookingAssignment::REQUESTED)->value('pujari_profile_id');

            // The booking keeps the time it was made with, unless another priest takes over.
            $samePriest = $booking->assignments()->where('is_primary', true)->value('pujari_profile_id') === (int) $validated['pujari_id'];
            if ($booking->pooja && Booking::supportsDuration() && ! ($samePriest && $booking->duration_minutes)) {
                $booking->duration_minutes = PriestPoojas::minutes($booking->pooja, PujariProfile::query()->with('services')->findOrFail($validated['pujari_id'])) ?? $booking->duration_minutes;
                $booking->save();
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

            return in_array((int) $validated['pujari_id'], PriestDiary::busyDuring($booking), true);
        });

        // A first priest gets the same Google Meet link, another priest a new one.
        app(BookingMeetings::class)->sync($booking);
        $emails = BookingEmails::priestAssigned($booking->fresh(), $oldPriestId, (int) $validated['pujari_id']);

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Priest assigned successfully.'
            . ($alsoBooked ? ' Please note: this priest already has another booking at this time.' : '') . $emails['success'])->with('error', $emails['error']);
    }

    public function updateStatus(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Booking::STATUS_LABELS))],
            'reason' => 'required|string|max:500',
        ]);

        $wasCancelled = false;
        $neverBooked = false;
        $wasUnsettled = false;

        $overbooked = DB::transaction(function () use ($booking, $validated, &$wasCancelled, &$neverBooked, &$wasUnsettled) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $oldStatus = $booking->status;
            $newStatus = $validated['status'];
            $wasCancelled = $oldStatus === 'cancelled';
            $neverBooked = in_array($oldStatus, ['pending_payment', 'payment_failed'], true);
            $wasUnsettled = $oldStatus === 'payment_received_pending_resolution';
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

        // The customer and the assigned priest hear about a cancelled booking, and about one that is on again.
        // A customer who never finished paying had no booking to lose, so they are not emailed.
        $cancelled = $validated['status'] === 'cancelled';
        $priest = $cancelled || $wasCancelled
            ? $booking->assignments()->where('is_primary', true)->where('status', '!=', BookingAssignment::REQUESTED)->with('pujariProfile.user')->first()?->pujariProfile
            : null;
        // Cancelled: the Google Meet link is no longer shown. Confirmed (again): a new link.
        app(BookingMeetings::class)->sync($booking);
        $emails = BookingEmails::statusChanged($booking->fresh(), $priest, $cancelled, $wasCancelled || ($cancelled && ! $neverBooked), $validated['reason'],
            firstConfirmed: $validated['status'] === 'confirmed' && ($neverBooked || $wasUnsettled));

        return redirect()->route('admin.bookings.show', $booking)->with('success', 'Booking status updated.'
            . ($overbooked ? ' Please note: this time slot was already full, so it now has one booking more than planned.' : '') . $emails['success'])->with('error', $emails['error']);
    }

    /** What the booking can be changed to from here. Online payment statuses are set by the website only. */
    private function nextStatuses(Booking $booking): array
    {
        $options = match ($booking->status) {
            'pending_payment', 'payment_failed', 'payment_received_pending_resolution', 'cancelled' => ['confirmed', 'cancelled'],
            default => array_merge(
                ['confirmed'],
                $booking->assignments()->where('status', '!=', BookingAssignment::REQUESTED)->exists() ? ['assigned'] : [],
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
