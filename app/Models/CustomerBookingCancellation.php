<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * A booking the customer cancelled from their website account (table created
 * by the website migration 2026_12_14_000201). Refunds are paid by hand from
 * the PayU dashboard (Cashfree for payments made before the switch) and then marked processed here.
 */
class CustomerBookingCancellation extends Model
{
    public const REFUND_NOT_APPLICABLE = 'not_applicable';
    public const REFUND_PENDING = 'pending';
    public const REFUND_PROCESSED = 'processed';

    public const REFUND_STATUSES = [
        self::REFUND_PENDING => 'Refund pending',
        self::REFUND_PROCESSED => 'Refunded',
        self::REFUND_NOT_APPLICABLE => 'No refund due',
    ];

    public const TYPES = ['pooja' => 'Pooja', 'priest' => 'Priest', 'astrology' => 'Astrology'];

    protected $fillable = [
        'refund_status', 'refund_reference', 'admin_remarks', 'processed_by_user_id', 'refund_processed_at',
    ];

    protected $casts = [
        'booking_id' => 'integer',
        'service_starts_at' => 'datetime',
        'hours_before' => 'decimal:2',
        'refund_percent' => 'integer',
        'paid_amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'refund_processed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by_user_id');
    }

    public static function available(): bool
    {
        static $ok = null;

        try {
            return $ok ??= Schema::hasTable('customer_booking_cancellations');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Refunds still to be paid (sidebar badge). */
    public static function pendingCount(): int
    {
        return self::available() ? self::query()->where('refund_status', self::REFUND_PENDING)->count() : 0;
    }

    public static function forBooking(string $type, int $id): ?self
    {
        return self::available() ? self::query()->where('booking_type', $type)->where('booking_id', $id)->first() : null;
    }

    /** Admin page of the booking this cancellation belongs to. */
    public function bookingUrl(): string
    {
        return match ($this->booking_type) {
            'pooja' => route('admin.bookings.show', $this->booking_id),
            'priest' => route('admin.priest-bookings.show', $this->booking_id),
            default => route('admin.astrology.show', $this->booking_id),
        };
    }

    public function refundBadge(): string
    {
        return match ($this->refund_status) {
            self::REFUND_PENDING => 'bg-warning text-dark',
            self::REFUND_PROCESSED => 'bg-success',
            default => 'bg-secondary',
        };
    }
}