<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PoojaCategory extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'pooja_categories';

    protected $fillable = [
		'category_code',
        'name',
        'slug',
        'description',
        'image_url',
    ];
	
	public function poojas(): HasMany
	{
	return $this->hasMany(Pooja::class, 'pooja_category_id');
	}
}