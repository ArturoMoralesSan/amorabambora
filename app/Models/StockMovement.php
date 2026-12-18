<?php

namespace App\Models;

use App\Support\Notify;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public const TYPES = [
        'entry' => 'Entrada',
        'adjust' => 'Ajuste',
        'waste' => 'Merma',
        'sale' => 'Venta',
        'return' => 'Devolución',
    ];

    protected $fillable = [
        'product_id',
        'user_id',
        'type',
        'quantity',
        'stock_after',
        'note',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'stock_after' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Cambia la existencia y deja el movimiento registrado. */
    public static function record(Product $product, string $type, int $quantity, ?string $note = null): void
    {
        if (! $product->track_stock || $quantity === 0) {
            return;
        }

        $product->increment('stock', $quantity);
        $product->refresh();

        static::create([
            'product_id' => $product->id,
            'user_id' => auth()->id(),
            'type' => $type,
            'quantity' => $quantity,
            'stock_after' => $product->stock,
            'note' => $note,
        ]);

        // Solo avisa al cruzar el mínimo, no en cada venta siguiente.
        if ($quantity < 0 && $product->stock <= $product->min_stock && $product->stock - $quantity > $product->min_stock) {
            Notify::staff('inventory.view', 'Existencia baja', "{$product->name}: quedan {$product->stock}.", '/admin/products');
        }
    }
}
