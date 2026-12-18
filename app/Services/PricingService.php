<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Offer;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Aplica ofertas y cupones. Lo usan las reservaciones y el punto de venta.
 *
 * Regla: cada renglón recibe solo su mejor oferta (no se acumulan) y el cupón
 * se aplica después, sobre lo que queda.
 */
class PricingService
{
    /** @var Collection<int, Offer>|null */
    private ?Collection $offers = null;

    /**
     * @param  array<int, array<string, mixed>>  $lines  Cada uno con category, service_id, product_id, quantity y unit_price
     * @param  array{email?: ?string, phone?: ?string}  $customer
     * @return array{lines: array<int, array<string, mixed>>, subtotal: float, discount: float, coupon: ?Coupon, coupon_discount: float, total: float}
     */
    public function price(array $lines, ?string $couponCode = null, array $customer = []): array
    {
        $this->offers ??= Offer::query()->current()->get();

        $subtotal = $discount = 0.0;

        foreach ($lines as &$line) {
            $amount = round($line['unit_price'] * $line['quantity'], 2);
            $line['discount'] = 0.0;
            $line['offer_name'] = null;

            foreach ($this->offers as $offer) {
                $value = $offer->discountFor($line);

                if ($value > $line['discount']) {
                    $line['discount'] = $value;
                    $line['offer_name'] = $offer->name;
                }
            }

            $line['total'] = round($amount - $line['discount'], 2);
            $subtotal += $amount;
            $discount += $line['discount'];
        }
        unset($line);

        $net = round($subtotal - $discount, 2);
        $coupon = filled($couponCode) ? $this->coupon($couponCode, $net, $customer) : null;
        $couponDiscount = $coupon
            ? round(min($net, $coupon->type === 'percent' ? $net * $coupon->value / 100 : $coupon->value), 2)
            : 0.0;

        return [
            'lines' => $lines,
            'subtotal' => round($subtotal, 2),
            'discount' => round($discount, 2),
            'coupon' => $coupon,
            'coupon_discount' => $couponDiscount,
            'total' => round($net - $couponDiscount, 2),
        ];
    }

    /** @param  array{email?: ?string, phone?: ?string}  $customer */
    private function coupon(string $code, float $net, array $customer): Coupon
    {
        $coupon = Coupon::query()->where('code', mb_strtoupper(trim($code)))->first();
        $today = today()->toDateString();

        $error = match (true) {
            ! $coupon || ! $coupon->is_active => 'El cupón no existe o ya no está activo.',
            $coupon->starts_on && $coupon->starts_on->toDateString() > $today => 'El cupón todavía no está vigente.',
            $coupon->ends_on && $coupon->ends_on->toDateString() < $today => 'El cupón ya venció.',
            $net < $coupon->min_total => 'El cupón aplica en compras desde $'.number_format($coupon->min_total, 2).'.',
            $coupon->max_uses !== null && $coupon->uses() >= $coupon->max_uses => 'El cupón ya se agotó.',
            $coupon->max_uses_per_customer !== null
                && (filled($customer['email'] ?? null) || filled($customer['phone'] ?? null))
                && $coupon->usesBy($customer['email'] ?? null, $customer['phone'] ?? null) >= $coupon->max_uses_per_customer => 'Ya usaste este cupón.',
            default => null,
        };

        if ($error) {
            throw ValidationException::withMessages(['coupon' => $error]);
        }

        return $coupon;
    }
}
