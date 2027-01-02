<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_profile_id',
        'temple_pooja_id',
        'booking_slot_id',
        'currency_id',
        'booking_id',
        'reference_id',
        'service_mode',
        'status',
        'booking_date',
        'start_time',
        'end_time',
        'duration_minutes',
        'timezone',
        'pooja_amount',
        'extras_amount',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'payment_confirmed_at',
        'confirmed_at',
        'completed_at',
        'cancelled_at',
        'customer_notes',
    ];

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'duration_minutes' => 'integer',
            'pooja_amount' => 'decimal:2',
            'extras_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'payment_confirmed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Every status a pooja booking can have, with its name in the admin panel. */
    public const STATUS_LABELS = [
        'pending_payment' => 'Pending payment',
        'payment_failed' => 'Payment failed',
        'payment_received_pending_resolution' => 'Paid, slot not available',
        'confirmed' => 'Confirmed',
        'assigned' => 'Priest assigned',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    /** Statuses in which a booking takes one place of its time slot. */
    public const SLOT_STATUSES = ['confirmed', 'assigned', 'in_progress', 'completed'];

    public static function statusLabel(?string $status): string
    {
        return self::STATUS_LABELS[$status] ?? \Illuminate\Support\Str::headline((string) $status);
    }

    /** False until deploy/pooja-times.sql has been run. Until then the time saved with the pooja is used, as before. */
    public static function supportsDuration(): bool
    {
        static $supported = null;

        return $supported ??= \Illuminate\Support\Facades\Schema::hasColumn('bookings', 'duration_minutes');
    }

    /** The minutes column for queries on "bookings as b" joined with "poojas as p". */
    public static function minutesColumn(): string
    {
        return self::supportsDuration() ? 'b.duration_minutes' : 'p.duration_minutes';
    }

    /** Minutes the priest of this booking takes, as saved when they were chosen or assigned. Null: not known. */
    public function poojaMinutes(): ?int
    {
        return (self::supportsDuration() ? $this->duration_minutes : ($this->pooja ?? $this->templePooja?->pooja)?->duration_minutes) ?: null;
    }

    /** The "How" filter of the bookings list. Every booking is under exactly one of them. */
    public const HOW_FILTERS = ['online' => 'Online', 'offline' => 'In person'];

    /** Saved modes of a pooja performed online. */
    private const ONLINE_MODES = ['online', 'virtual', 'digital', 'live', 'live_stream', 'remote', 'e_pooja'];

    /**
     * How the pooja is performed, for the team (the website words it the same way for customers).
     *
     * New bookings save "online" (ServiceMode on the website). Older ones booked directly carry the
     * database default "offline", but they are performed online too.
     * Wording only: the refund rule reads service_mode itself (hasOnlineRefundRule()). Keep scopeHow() in step.
     */
    public function serviceModeLabel(): string
    {
        $mode = strtolower(trim((string) $this->service_mode));
        $direct = $this->pooja_id && ! $this->temple_pooja_id;

        return match ($mode) {
            '', 'offline' => $direct ? 'Online' : 'At the temple',
            'temple' => 'At the temple',
            'online', 'virtual' => 'Online',
            'home', 'at_home' => "At the devotee's home",
            'hybrid' => 'Temple or online',
            default => \Illuminate\Support\Str::headline($mode),
        };
    }

    /** The website's refund rule for a pooja or priest booking with this saved mode: 24 hours, or the older 72 and 24 hours. */
    public static function hasOnlineRefundRule(?string $mode): bool
    {
        return in_array(strtolower(trim((string) $mode)), self::ONLINE_MODES, true);
    }

    /** Bookings under one HOW_FILTERS key, matching serviceModeLabel(). Any other key changes nothing. */
    public function scopeHow(Builder $query, string $how): void
    {
        $online = fn (Builder $q) => $q->whereIn('service_mode', self::ONLINE_MODES)
            ->orWhere(fn (Builder $direct) => $direct->whereIn('service_mode', ['', 'offline'])->whereNotNull('pooja_id')->whereNull('temple_pooja_id'));

        match ($how) {
            'online' => $query->where($online),
            'offline' => $query->whereNot($online),
            default => null,
        };
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

    public function pooja(): BelongsTo
    {
        // Includes a pooja archived later, so its bookings keep the name.
        return $this->belongsTo(Pooja::class)->withTrashed();
    }

    public function poojaPricing(): BelongsTo
    {
        return $this->belongsTo(PoojaPricing::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->latest("id");
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(BookingDeliverable::class);
    }

    public function templePooja(): BelongsTo
    {
        return $this->belongsTo(TemplePooja::class);
    }

    public function bookingSlot(): BelongsTo
    {
        return $this->belongsTo(BookingSlot::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class);
    }

    public function slotLocks(): HasMany
    {
        return $this->hasMany(BookingSlotLock::class, 'booking_slot_id', 'booking_slot_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(BookingAssignment::class);
    }

    public function sankalpam(): HasOne
    {
        return $this->hasOne(BookingSankalpam::class);
    }

    public function extras(): HasMany
    {
        return $this->hasMany(BookingExtra::class);
    }

    public function address(): HasOne
    {
        return $this->hasOne(BookingAddress::class);
    }

    public function cancellations(): HasMany
    {
        return $this->hasMany(BookingCancellation::class);
    }

    public function reschedules(): HasMany
    {
        return $this->hasMany(BookingReschedule::class);
    }
}
