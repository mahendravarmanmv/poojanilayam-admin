<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of the 12 rashis on the Astrology page (rows are created by the migration).
 */
class ZodiacSign extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'english_name',
        'symbol',
        'date_range',
        'element',
        'ruling_planet',
        'description',
        'status',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    /** Symbol forced to plain-text style, so browsers do not swap in a coloured emoji. */
    public function glyph(): string
    {
        return preg_replace('/[\x{FE0E}\x{FE0F}]+$/u', '', (string) $this->symbol) . "\u{FE0E}";
    }

    public function horoscopes(): HasMany
    {
        return $this->hasMany(DailyHoroscope::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
