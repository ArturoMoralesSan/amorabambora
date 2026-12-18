<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReservationItem extends Model
{
    protected $fillable = [
        'reservation_id',
        'service_id',
        'product_id',
        'pet_id',
        'category',
        'description',
        'pet_name',
        'size',
        'long_hair',
        'quantity',
        'unit_price',
        'discount',
        'offer_name',
        'total',
        'starts_on',
        'ends_on',
        'arrival_time',
    ];

    protected $casts = [
        'long_hair' => 'boolean',
        'quantity' => 'integer',
        'unit_price' => 'float',
        'discount' => 'float',
        'total' => 'float',
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ReservationSlot::class);
    }
}
