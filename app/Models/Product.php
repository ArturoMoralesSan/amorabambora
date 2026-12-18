<?php

namespace App\Models;

use App\Models\Concerns\HasGallery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasGallery;

    protected $fillable = [
        'category',
        'name',
        'sku',
        'description',
        'image',
        'price',
        'track_stock',
        'stock',
        'min_stock',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'track_stock' => 'boolean',
        'price' => 'float',
        'stock' => 'integer',
        'min_stock' => 'integer',
    ];

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function available(int $quantity): bool
    {
        return ! $this->track_stock || $this->stock >= $quantity;
    }
}
