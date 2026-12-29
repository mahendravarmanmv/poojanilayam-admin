<?php

namespace App\Services\Admin;

use App\Models\CustomerBookingCancellation;
use App\Models\PriestUpdate;
use Illuminate\Support\Facades\DB;

/**
 * What is waiting for the team right now. One database query gives every number, shared by the
 * menu badges, the bell and the dashboard (registered once per request in AppServiceProvider).
 */
class Attention
{
    private ?array $counts = null;

    /** @return array<string, int|float> */
    public function counts(): array
    {
        if ($this->counts !== null) {
            return $this->counts;
        }

        $queries = [
            'needs_priest' => "SELECT COUNT(*) FROM bookings WHERE status = 'confirmed' AND deleted_at IS NULL",
            'no_slot' => "SELECT COUNT(*) FROM bookings WHERE status = 'payment_received_pending_resolution' AND deleted_at IS NULL",
            'priest_review' => "SELECT COUNT(*) FROM priest_bookings WHERE booking_status = 'payment_review'",
            'orders' => "SELECT COUNT(*) FROM orders WHERE COALESCE(fulfillment_status, status) = 'pending' AND (payment_status = 'paid' OR payment_method = 'cod') AND deleted_at IS NULL",
            'priests' => "SELECT COUNT(*) FROM pujari_profiles WHERE verification_status = 'pending'",
            'pooja_requests' => "SELECT COUNT(*) FROM poojas WHERE status = 'pending' AND deleted_at IS NULL",
            'reviews' => "SELECT COUNT(*) FROM reviews WHERE status = 'pending' AND deleted_at IS NULL",
            'enquiries' => "SELECT COUNT(*) FROM contact_enquiries WHERE status = 'new' AND deleted_at IS NULL",
            'tickets' => "SELECT COUNT(*) FROM support_tickets WHERE status IN ('open', 'in_progress') AND deleted_at IS NULL",
        ];

        if (CustomerBookingCancellation::available()) {
            $queries['refunds'] = "SELECT COUNT(*) FROM customer_booking_cancellations WHERE refund_status = 'pending'";
            $queries['refund_amount'] = "SELECT COALESCE(SUM(refund_amount), 0) FROM customer_booking_cancellations WHERE refund_status = 'pending'";
        }

        if (PriestUpdate::available()) {
            $queries['priest_changes'] = 'SELECT COUNT(*) FROM priest_updates WHERE submitted_at IS NOT NULL';
        }

        $select = implode(', ', array_map(fn ($sql, $name) => "({$sql}) AS {$name}", $queries, array_keys($queries)));

        $this->counts = array_map(fn ($value) => $value + 0, (array) DB::selectOne("SELECT {$select}")) + ['refunds' => 0, 'refund_amount' => 0, 'priest_changes' => 0];

        return $this->counts;
    }

    public function get(string $name): int
    {
        return (int) ($this->counts()[$name] ?? 0);
    }

    /**
     * Jobs for people, most urgent first. Only jobs that have something waiting.
     *
     * @return array<int, array{count: int, text: string, note: string, icon: string, tone: string, url: string}>
     */
    public function jobs(): array
    {
        $many = fn (int $n, string $one, string $more) => $n === 1 ? $one : $more;
        $c = array_map('intval', $this->counts());

        $jobs = [
            [$c['no_slot'], $many($c['no_slot'], 'paid pooja booking has no time slot', 'paid pooja bookings have no time slot'), 'The slot filled up while paying. Call the devotee.', 'exclamation-octagon', 'danger', route('admin.bookings.index', ['status' => 'payment_received_pending_resolution'])],
            [$c['priest_review'], $many($c['priest_review'], 'priest booking to check', 'priest bookings to check'), 'Paid, but the time clashed with another booking.', 'person-exclamation', 'danger', route('admin.priest-bookings.index', ['booking_status' => 'payment_review'])],
            [$c['refunds'], $many($c['refunds'], 'refund to pay', 'refunds to pay'), '₹' . number_format((float) $this->counts()['refund_amount'], 2) . ' to send from PayU.', 'arrow-counterclockwise', 'danger', route('admin.cancellations.index', ['refund_status' => 'pending'])],
            [$c['needs_priest'], $many($c['needs_priest'], 'pooja booking needs a priest', 'pooja bookings need a priest'), 'Confirmed, but nobody is assigned yet.', 'calendar-check', 'warning', route('admin.bookings.index', ['status' => 'confirmed'])],
            [$c['orders'], $many($c['orders'], 'store order to pack', 'store orders to pack'), 'Paid or cash on delivery.', 'box-seam', 'warning', route('admin.orders.index', ['status' => 'pending'])],
            [$c['priests'], $many($c['priests'], 'priest to approve', 'priests to approve'), 'Registered and waiting for your decision.', 'person-badge', 'warning', route('admin.verifications.pujaris.index', ['status' => 'pending'])],
            [$c['pooja_requests'], $many($c['pooja_requests'], 'new pooja to approve', 'new poojas to approve'), 'Asked for by a priest. Hidden until you approve.', 'flower1', 'warning', route('admin.poojas.index', ['status' => 'pending'])],
            [$c['priest_changes'], $many($c['priest_changes'], 'priest changed their details', 'priests changed their details'), 'Not on the website until you accept.', 'arrow-left-right', 'warning', route('admin.verifications.pujaris.index', ['changes' => 1])],
            [$c['enquiries'], $many($c['enquiries'], 'new enquiry', 'new enquiries'), 'Sent from the website contact page.', 'envelope', 'info', route('admin.enquiries.index', ['status' => 'new'])],
            [$c['tickets'], $many($c['tickets'], 'open support ticket', 'open support tickets'), 'Customers waiting for an answer.', 'headset', 'info', route('admin.support.index')],
            [$c['reviews'], $many($c['reviews'], 'review to approve', 'reviews to approve'), 'Hidden on the website until you approve.', 'star-half', 'info', route('admin.reviews.index', ['status' => 'pending'])],
        ];

        return array_values(array_map(
            fn ($job) => array_combine(['count', 'text', 'note', 'icon', 'tone', 'url'], $job),
            array_filter($jobs, fn ($job) => $job[0] > 0),
        ));
    }
}
