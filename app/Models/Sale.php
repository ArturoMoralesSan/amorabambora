<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $fillable = [
        'folio',
        'user_id',
        'status',
        'subtotal',
        'discount',
        'coupon_id',
        'coupon_code',
        'coupon_discount',
        'total',
        'cancel_reason',
    ];

    protected $casts = [
        'subtotal' => 'float',
        'discount' => 'float',
        'coupon_discount' => 'float',
        'total' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
