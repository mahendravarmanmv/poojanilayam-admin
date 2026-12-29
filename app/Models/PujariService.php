<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PujariService extends Model
{
    protected $table = 'pujari_services';

    protected $fillable = [
        'pujari_profile_id',
        'pooja_id',
        'service_name',
        'description',
        'price',
		'duration_minutes',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
			'duration_minutes' => 'integer',
        ];
    }

    public function pujariProfile(): BelongsTo
    {
        return $this->belongsTo(
            PujariProfile::class,
            'pujari_profile_id'
        );
    }

    /** The pooja in the central list. Null for services typed freely before that list existed. */
    public function pooja(): BelongsTo
    {
        return $this->belongsTo(Pooja::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(PujariServicePackage::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Services devotees can book: switched on, and their pooja (if linked) is on the website too. */
    public function scopeOnWebsite(Builder $query): void
    {
        $query->where($this->qualifyColumn('is_active'), true)
            ->where($this->qualifyColumn('price'), '>', 0)
            ->where(fn (Builder $linked) => $linked
                ->whereNull($this->qualifyColumn('pooja_id'))
                ->orWhereHas('pooja', fn (Builder $pooja) => $pooja->where('is_active', true)->where('status', 'active')));
    }

    /**
     * The packages, or one "Standard" package with the service price for services saved without any.
     *
     * @return Collection<int, PujariServicePackage>
     */
    public function offers(): Collection
    {
        return $this->packages->isNotEmpty()
            ? $this->packages
            : collect([new PujariServicePackage(['type' => 'standard', 'title' => 'Standard', 'price' => $this->price])]);
    }
}
