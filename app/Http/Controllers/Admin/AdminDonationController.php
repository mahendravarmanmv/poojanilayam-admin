<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\DonationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AdminDonationController extends Controller
{
    private const STATUSES = ['pending', 'processing', 'successful', 'failed', 'cancelled', 'refunded'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', 'in:' . implode(',', self::STATUSES)],
            'type' => ['nullable', 'integer', 'exists:donation_types,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = Donation::query()->with([
            'donationType:id,name',
            'donationCampaign:id,name',
            'temple:id,name',
            'receipt:id,donation_id,receipt_number,status,issued_at',
            'payments:id,donation_id,gateway,gateway_order_id,gateway_payment_id,payment_status,paid_at',
        ])->latest('created_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['type'])) {
            $query->where('donation_type_id', $filters['type']);
        }

        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', $this->indiaDay($filters['from']));
        }

        if (! empty($filters['to'])) {
            $query->where('created_at', '<', $this->indiaDay($filters['to'], 1));
        }

        if (! empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('donation_id', 'like', "%{$term}%")
                    ->orWhere('reference_id', 'like', "%{$term}%")
                    ->orWhere('payment_reference', 'like', "%{$term}%")
                    ->orWhere('donor_name', 'like', "%{$term}%")
                    ->orWhere('donor_email', 'like', "%{$term}%")
                    ->orWhere('donor_mobile', 'like', "%{$term}%")
                    ->orWhereHas('payments', fn (Builder $r) => $r->where('gateway_order_id', 'like', "%{$term}%"))
                    ->orWhereHas('receipt', fn (Builder $r) => $r->where('receipt_number', 'like', "%{$term}%"))
                    ->orWhereHas('donationType', fn (Builder $r) => $r->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('donationCampaign', fn (Builder $r) => $r->where('name', 'like', "%{$term}%"));
            });
        }

        $donations = $query->paginate(15)->withQueryString();

        $totals = Donation::query()
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw("SUM(CASE WHEN status = 'successful' THEN 1 ELSE 0 END) as paid_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'successful' THEN amount ELSE 0 END), 0) as paid_amount")
            ->selectRaw("SUM(CASE WHEN status IN ('pending','processing') THEN 1 ELSE 0 END) as pending_count")
            ->selectRaw("SUM(CASE WHEN status IN ('failed','cancelled') THEN 1 ELSE 0 END) as failed_count")
            ->first();

        $donationTypes = DonationType::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);

        return view('admin.donations.index', [
            'donations' => $donations,
            'totals' => $totals,
            'donationTypes' => $donationTypes,
            'statuses' => self::STATUSES,
        ]);
    }

    public function show(Donation $donation): View
    {
        $donation->load([
            'donationType', 'donationCampaign', 'temple', 'currency',
            'receipt', 'statusHistories.changedBy', 'payments',
        ]);

        return view('admin.donations.show', compact('donation'));
    }

    /** Start of an India calendar day (plus $addDays) in UTC, the way timestamps are stored. */
    private function indiaDay(string $date, int $addDays = 0): Carbon
    {
        return Carbon::parse($date, 'Asia/Kolkata')->startOfDay()->addDays($addDays)->utc();
    }
}
