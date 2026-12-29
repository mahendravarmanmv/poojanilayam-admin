<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Schema;

class Pooja extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'poojas';

    protected $fillable = [
        'pooja_code',
        'pooja_category_id',
        'name',
        'slug',
        'short_description',
        'description',
        'duration_minutes',
        'status',
        'is_featured',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_featured'      => 'boolean',
        'is_active'        => 'boolean',
        'duration_minutes' => 'integer',
        'sort_order'       => 'integer',
    ];

    /** The priest who asked for this pooja (it was missing from the list). */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(PujariProfile::class, 'requested_by_pujari_id');
    }

    /** This pooja as performed by priests, each with their own packages. */
    public function services(): HasMany
    {
        return $this->hasMany(PujariService::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PoojaCategory::class, 'pooja_category_id');
    }

    public function details(): HasOne
    {
        return $this->hasOne(PoojaDetail::class, 'pooja_id');
    }

    /** Samagri checklist rows (pooja_requirements). */
    public function requirements(): HasMany
    {
        return $this->hasMany(PoojaRequirement::class, 'pooja_id')->orderBy('sort_order');
    }

    public function pricings(): HasMany
    {
        return $this->hasMany(PoojaPricing::class, 'pooja_id');
    }

    // Alias for compatibility
    public function pricing(): HasMany
    {
        return $this->hasMany(PoojaPricing::class, 'pooja_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PoojaMedia::class, 'pooja_id')->orderBy('sort_order');
    }

    public function primaryMedia(): HasOne
    {
        return $this->hasOne(PoojaMedia::class, 'pooja_id')
            ->orderByDesc('is_featured')
            ->orderBy('sort_order');
    }

    /** Priests ticked as performing this pooja. */
    public function priests(): BelongsToMany
    {
        return $this->belongsToMany(PujariProfile::class, 'pooja_priests', 'pooja_id', 'pujari_profile_id');
    }

    /** False until deploy/pooja-priests.sql (website folder) has been run, so nothing breaks before that. */
    public static function priestTicksAvailable(): bool
    {
        static $ok = null;

        try {
            return $ok ??= Schema::hasTable('pooja_priests');
        } catch (\Throwable) {
            return false;
        }
    }

	public function gods(): BelongsToMany
	{
	return $this->belongsToMany(
		God::class,
		'god_poojas',
		'pooja_id',
		'god_id'
	)->withPivot([
		'sort_order',
		'is_primary',
		'is_active',
	])->withTimestamps();
	}
}