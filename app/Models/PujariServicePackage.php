<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One price package a priest offers for a pooja: Basic, Standard, Premium or a name of their own.
 * Packages belong to the priest's service, never to the central pooja, so every priest has their own.
 * The same class lives in the website and admin repos; keep both copies in step.
 */
class PujariServicePackage extends Model
{
    public const TYPES = ['basic' => 'Basic', 'standard' => 'Standard', 'premium' => 'Premium', 'custom' => 'Custom Package'];

    protected $fillable = ['pujari_service_id', 'type', 'title', 'price', 'discount_price', 'description', 'includes_samagri', 'sort_order'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'discount_price' => 'decimal:2',
            'includes_samagri' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(PujariService::class, 'pujari_service_id');
    }

    /** What the devotee pays before taxes. */
    public function payable(): float
    {
        return round((float) ($this->discount_price ?? $this->price), 2);
    }
}
