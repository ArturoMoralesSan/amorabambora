<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code',
        'description',
        'type',
        'value',
        'min_total',
        'max_uses',
        'max_uses_per_customer',
        'starts_on',
        'ends_on',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'value' => 'float',
        'min_total' => 'float',
        'max_uses' => 'integer',
        'max_uses_per_customer' => 'integer',
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
    ];

    /** Veces usado: reservaciones vigentes más ventas de mostrador no canceladas. */
    public function uses(): int
    {
        return $this->reservationUses()->count()
            + Sale::query()->where('coupon_id', $this->id)->where('status', '!=', 'cancelled')->count();
    }

    public function usesBy(?string $email, ?string $phone): int
    {
        return $this->reservationUses()
            ->where(fn (Builder $q) => $q
                ->when($phone, fn (Builder $q) => $q->orWhere('contact_phone', $phone))
                ->when($email, fn (Builder $q) => $q->orWhere('contact_email', $email)))
            ->count();
    }

    private function reservationUses(): Builder
    {
        return Reservation::query()->where('coupon_id', $this->id)->occupying();
    }
}
