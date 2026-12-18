<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reservation extends Model
{
    public const STATUSES = [
        'pending' => 'Pendiente de pago',
        'confirmed' => 'Confirmada',
        'in_progress' => 'En servicio',
        'completed' => 'Terminada',
        'cancelled' => 'Cancelada',
        'expired' => 'Vencida',
    ];

    protected $fillable = [
        'code',
        'token',
        'customer_id',
        'user_id',
        'source',
        'status',
        'contact_name',
        'contact_phone',
        'contact_email',
        'subtotal',
        'discount',
        'coupon_id',
        'coupon_code',
        'coupon_discount',
        'total',
        'notes',
        'internal_notes',
        'stock_applied',
        'needs_attention',
        'starts_on',
        'expires_at',
        'confirmed_at',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $casts = [
        'subtotal' => 'float',
        'discount' => 'float',
        'coupon_discount' => 'float',
        'total' => 'float',
        'stock_applied' => 'boolean',
        'needs_attention' => 'boolean',
        'starts_on' => 'date:Y-m-d',
        'expires_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReservationItem::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ReservationSlot::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Las que ocupan cupo: todo menos canceladas, vencidas y pendientes cuyo tiempo de pago ya pasó. */
    public function scopeOccupying(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereIn('status', ['confirmed', 'in_progress', 'completed'])
            ->orWhere(fn (Builder $q) => $q
                ->where('status', 'pending')
                ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))));
    }

    /** Marca como vencidas las que no se pagaron a tiempo. Sin cron: se llama al consultar. */
    public static function expireStale(): void
    {
        static::query()->where('status', 'pending')->where('expires_at', '<=', now())->update(['status' => 'expired']);
    }

    public function paid(): float
    {
        return (float) $this->payments()->where('status', 'approved')->sum('amount');
    }

    public function balance(): float
    {
        return round(max(0, $this->total - $this->paid()), 2);
    }
}
