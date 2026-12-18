<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Offer extends Model
{
    protected $fillable = [
        'name',
        'description',
        'image',
        'type',
        'value',
        'scope',
        'category',
        'service_id',
        'product_id',
        'min_quantity',
        'starts_on',
        'ends_on',
        'is_active',
        'show_on_site',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'show_on_site' => 'boolean',
        'value' => 'float',
        'min_quantity' => 'integer',
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Ofertas activas y dentro de vigencia hoy. */
    public function scopeCurrent(Builder $query): void
    {
        $today = today()->toDateString();

        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    /**
     * Descuento que da sobre un renglón (0 si no aplica).
     *
     * @param  array<string, mixed>  $line
     */
    public function discountFor(array $line): float
    {
        $applies = match ($this->scope) {
            'all' => true,
            'category' => $this->category === $line['category'],
            'service' => $this->service_id !== null && $this->service_id === $line['service_id'],
            'product' => $this->product_id !== null && $this->product_id === $line['product_id'],
            default => false,
        };

        if (! $applies || $line['quantity'] < $this->min_quantity) {
            return 0;
        }

        $amount = $line['unit_price'] * $line['quantity'];

        return round(min($amount, $this->type === 'percent' ? $amount * $this->value / 100 : $this->value), 2);
    }
}
