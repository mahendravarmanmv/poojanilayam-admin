<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerBookingCancellation;
use App\Models\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Bookings customers cancelled from their website account, and the refunds
 * the cancellation policy gives them. The refund itself is issued by hand from
 * the PayU dashboard (or Cashfree for bookings paid before the switch); this screen records that it was paid.
 */
class AdminCancellationController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(CustomerBookingCancellation::available(), 404);

        $status = array_key_exists((string) $request->query('refund_status'), CustomerBookingCancellation::REFUND_STATUSES)
            ? $request->query('refund_status') : null;
        $type = array_key_exists((string) $request->query('type'), CustomerBookingCancellation::TYPES)
            ? $request->query('type') : null;
        $search = trim((string) $request->query('search', ''));

        $cancellations = CustomerBookingCancellation::query()
            ->with('user:id,name,email,mobile')
            ->when($status, fn ($q) => $q->where('refund_status', $status))
            ->when($type, fn ($q) => $q->where('booking_type', $type))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $q->where(fn ($w) => $w->where('booking_reference', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('mobile', 'like', $like)));
            })
            // Refunds still to pay first, then newest.
            ->orderByRaw("CASE WHEN refund_status = 'pending' THEN 0 ELSE 1 END")
            ->latest('cancelled_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.cancellations.index', [
            'cancellations' => $cancellations,
            'refundStatuses' => CustomerBookingCancellation::REFUND_STATUSES,
            'types' => CustomerBookingCancellation::TYPES,
            'pendingTotal' => (float) CustomerBookingCancellation::query()->where('refund_status', CustomerBookingCancellation::REFUND_PENDING)->sum('refund_amount'),
            'pendingCount' => CustomerBookingCancellation::pendingCount(),
        ]);
    }

    /** Record that the refund was paid from the payment gateway dashboard (PayU, or Cashfree for older payments). */
    public function markRefunded(Request $request, CustomerBookingCancellation $cancellation): RedirectResponse
    {
        $validated = $request->validate([
            'refund_reference' => ['required', 'string', 'max:120'],
            'admin_remarks' => ['nullable', 'string', 'max:1000'],
        ], [
            'refund_reference.required' => 'Enter the PayU refund ID (or Cashfree refund ID for older payments) or the bank reference.',
        ]);

        if ($cancellation->refund_status !== CustomerBookingCancellation::REFUND_PENDING) {
            return back()->with('error', 'This refund is not pending.');
        }

        DB::transaction(function () use ($request, $cancellation, $validated) {
            $cancellation->update([
                'refund_status' => CustomerBookingCancellation::REFUND_PROCESSED,
                'refund_reference' => trim($validated['refund_reference']),
                'admin_remarks' => $validated['admin_remarks'] ?? null,
                'processed_by_user_id' => $request->user()?->id,
                'refund_processed_at' => now(),
            ]);

            // Keep the pooja booking's own cancellation row in step.
            if ($cancellation->booking_type === 'pooja') {
                DB::table('booking_cancellations')
                    ->where('booking_id', $cancellation->booking_id)
                    ->update(['refund_status' => 'processed', 'updated_at' => now()]);
            }

            if ($cancellation->user_id) {
                Notification::query()->create([
                    'notification_id' => (string) Str::uuid(),
                    'user_id' => $cancellation->user_id,
                    'event_type' => 'booking.refund_processed',
                    'notifiable_type' => 'App\\Models\\CustomerBookingCancellation',
                    'notifiable_id' => $cancellation->id,
                    'title' => 'Refund of ₹' . number_format((float) $cancellation->refund_amount, 2) . ' issued',
                    'body' => 'We have refunded ₹' . number_format((float) $cancellation->refund_amount, 2) . ' for booking ' . $cancellation->booking_reference
                        . ' to your original payment method (reference ' . trim($validated['refund_reference']) . '). Your bank usually credits it within 5 to 7 working days.',
                    'data' => [
                        // Path on the website (the customer's booking page).
                        'url' => '/dashboard/bookings/' . $cancellation->booking_type . '/' . rawurlencode($cancellation->booking_reference),
                    ],
                    'priority' => 'normal',
                    'status' => 'sent',
                    'is_read' => false,
                    'sent_at' => now(),
                    'deduplication_key' => 'booking.refund.' . $cancellation->booking_type . '.' . $cancellation->booking_id,
                ]);
            }
        });

        return back()->with('success', 'Refund for ' . $cancellation->booking_reference . ' marked as paid. The customer has been notified.');
    }
}