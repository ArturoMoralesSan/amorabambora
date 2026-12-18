<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const METHODS = [
        'point' => 'Tarjeta con Point',
        'cash' => 'Efectivo',
        'transfer' => 'Transferencia',
        'mercadopago' => 'Mercado Pago en línea',
        'free' => 'Sin cargo',
    ];

    protected $fillable = [
        'reservation_id',
        'sale_id',
        'user_id',
        'method',
        'status',
        'amount',
        'external_reference',
        'mp_order_id',
        'mp_payment_id',
        'detail',
        'checkout_url',
        'paid_at',
        'refunded_at',
    ];

    protected $casts = [
        'amount' => 'float',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
