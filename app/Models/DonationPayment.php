<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Online payment attempt (PayU; older rows Cashfree) for a donation. Rows are written by the website;
 * the admin panel only reads them.
 */
class DonationPayment extends Model
{
    protected $fillable = [
        'donation_id',
        'gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'payment_session_id',
        'amount',
        'currency',
        'payment_status',
        'gateway_response',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'gateway_response' => 'array',
        'paid_at' => 'datetime',
    ];

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }

    public function paymentMethod(): ?string
    {
        // PayU stores its verify_payment details under 'payu' (mode = UPI, CC, NB...); Cashfree rows under 'payment'.
        if (! empty($this->gateway_response['payu']['mode'])) {
            return (string) $this->gateway_response['payu']['mode'];
        }

        $payment = $this->gateway_response['payment'] ?? [];

        return $payment['payment_group'] ?? (isset($payment['payment_method']) ? array_key_first((array) $payment['payment_method']) : null);
    }
}
