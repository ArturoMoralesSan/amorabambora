<?php

namespace App\Models;

use App\Models\Concerns\HasGallery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    use HasGallery;

    public const CATEGORIES = [
        'hotel' => 'Hotel',
        'grooming' => 'Estética',
        'daycare' => 'Guardería',
    ];

    public const SIZES = [
        'mini' => 'Mini',
        'chico' => 'Chico',
        'mediano' => 'Mediano',
        'grande' => 'Grande',
        'xl' => 'XL',
        'xxl' => 'XXL',
    ];

    protected $fillable = [
        'category',
        'name',
        'description',
        'image',
        'sessions',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sessions' => 'integer',
        'sort_order' => 'integer',
    ];

    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Precio para una mascota. Si la tabla no distingue pelo largo se usa el precio normal.
     */
    public function priceFor(string $size, bool $longHair): ?float
    {
        $prices = $this->prices->where('size', $size);
        $price = $prices->firstWhere('long_hair', $longHair) ?? $prices->firstWhere('long_hair', false);

        return $price ? (float) $price->price : null;
    }
}
