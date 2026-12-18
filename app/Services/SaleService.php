<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ventas de mostrador (café, galletas, alimento…).
 */
class SaleService
{
    public function __construct(private PricingService $pricing) {}

    /**
     * @param  array<int, array{id: int, quantity: int}>  $items
     * @return array<string, mixed>
     */
    public function quote(array $items, ?string $coupon): array
    {
        return $this->pricing->price($this->lines($items, false), $coupon);
    }

    /**
     * Registra la venta y aparta la existencia. Queda pendiente hasta que se apruebe el pago.
     *
     * @param  array<int, array{id: int, quantity: int}>  $items
     */
    public function create(array $items, ?string $coupon, User $user): Sale
    {
        return DB::transaction(function () use ($items, $coupon, $user) {
            $quote = $this->pricing->price($this->lines($items, true), $coupon);

            $sale = Sale::query()->create([
                'user_id' => $user->id,
                'status' => 'pending',
                'subtotal' => $quote['subtotal'],
                'discount' => $quote['discount'],
                'coupon_id' => $quote['coupon']?->id,
                'coupon_code' => $quote['coupon']?->code,
                'coupon_discount' => $quote['coupon_discount'],
                'total' => $quote['total'],
            ]);
            $sale->update(['folio' => 'V-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($quote['lines'] as $line) {
                $sale->items()->create($line);
                StockMovement::record(Product::query()->findOrFail($line['product_id']), 'sale', -$line['quantity'], "Venta {$sale->folio}");
            }

            return $sale;
        });
    }

    public function complete(Sale $sale): void
    {
        Sale::query()->whereKey($sale->id)->where('status', 'pending')->update(['status' => 'completed', 'updated_at' => now()]);
        $sale->refresh();
    }

    /** Cancela y regresa la existencia. */
    public function cancel(Sale $sale, string $reason): void
    {
        DB::transaction(function () use ($sale, $reason) {
            $fresh = Sale::query()->lockForUpdate()->with('items')->findOrFail($sale->id);

            if ($fresh->status === 'cancelled') {
                return;
            }

            foreach ($fresh->items as $item) {
                if ($product = Product::query()->lockForUpdate()->find($item->product_id)) {
                    StockMovement::record($product, 'return', $item->quantity, "Cancelación {$fresh->folio}");
                }
            }

            $fresh->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
        });

        $sale->refresh();
    }

    /**
     * @param  array<int, array{id: int, quantity: int}>  $items
     * @return array<int, array<string, mixed>>
     */
    private function lines(array $items, bool $lock): array
    {
        $quantities = [];

        foreach ($items as $row) {
            $quantities[$row['id']] = ($quantities[$row['id']] ?? 0) + (int) $row['quantity'];
        }

        // Siempre en el mismo orden, para que dos ventas no se bloqueen entre sí.
        ksort($quantities);

        $products = Product::query()->active()->whereIn('id', array_keys($quantities))
            ->when($lock, fn ($q) => $q->orderBy('id')->lockForUpdate())->get()->keyBy('id');

        $lines = [];

        foreach ($quantities as $id => $quantity) {
            $product = $products->get($id);

            if (! $product || ! $product->available($quantity)) {
                throw ValidationException::withMessages([
                    'items' => $product ? "Solo quedan {$product->stock} de {$product->name}." : 'Un producto ya no está disponible.',
                ]);
            }

            $lines[] = [
                'service_id' => null,
                'product_id' => $product->id,
                'category' => $product->category,
                'description' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $product->price,
            ];
        }

        return $lines;
    }
}
