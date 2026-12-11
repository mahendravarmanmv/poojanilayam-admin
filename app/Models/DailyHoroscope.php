<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A horoscope for one zodiac sign on one date, written in the admin panel.
 */
class DailyHoroscope extends Model
{
    /** Life areas shown as tabs/cards on the website, in display order. */
    public const AREAS = [
        'love' => ['Love', 'bi-heart'],
        'career' => ['Career', 'bi-briefcase'],
        'finance' => ['Finance', 'bi-currency-rupee'],
        'health' => ['Health', 'bi-heart-pulse'],
        'family' => ['Family', 'bi-house-heart'],
    ];

    protected $fillable = [
        'zodiac_sign_id',
        'horoscope_date',
        'rating',
        'summary',
        'overview',
        'love',
        'career',
        'finance',
        'health',
        'family',
        'lucky_number',
        'lucky_color',
        'lucky_time',
        'status',
    ];

    protected $casts = [
        'horoscope_date' => 'date',
        'rating' => 'float',
    ];

    public function sign(): BelongsTo
    {
        return $this->belongsTo(ZodiacSign::class, 'zodiac_sign_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }
}
