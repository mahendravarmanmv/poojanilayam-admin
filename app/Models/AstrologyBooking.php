<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AstrologyBooking extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'total_amount' => 'decimal:2',
            'payment_confirmed_at' => 'datetime',
            'accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

    public function astrologer(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class, 'astrologer_profile_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(AstrologyService::class, 'astrology_service_id');
    }

    public function consultation(): HasOne
    {
        return $this->hasOne(AstrologyConsultation::class, 'astrology_booking_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(AstrologyReport::class, 'astrology_booking_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(AstrologyBookingStatusHistory::class, 'astrology_booking_id')->latest('id');
    }
}
