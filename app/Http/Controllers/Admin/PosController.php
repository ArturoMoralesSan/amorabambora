<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Reservation;
use App\Services\MercadoPagoService;
use App\Services\PaymentService;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Punto de venta: productos de mostrador y cobro de reservaciones pendientes.
 */
class PosController extends Controller
{
    public function index(MercadoPagoService $mp): Response
    {
        Reservation::expireStale();

        return Inertia::render('admin/Pos', [
            'products' => Product::query()->active()->orderBy('category')->orderBy('name')
                ->get(['id', 'category', 'name', 'sku', 'image', 'price', 'track_stock', 'stock']),
            'reservations' => Reservation::query()->where('status', 'pending')->latest('id')->limit(30)
                ->get(['id', 'code', 'contact_name', 'total', 'starts_on']),
            'pointReady' => $mp->pointReady(),
        ]);
    }

    public function quote(Request $request, SaleService $sales): JsonResponse
    {
        $data = $this->cart($request);
        $quote = $sales->quote($data['items'], $data['coupon'] ?? null);

        return response()->json([...$quote, 'coupon' => $quote['coupon']?->code]);
    }

    public function store(Request $request, PaymentService $payments): JsonResponse
    {
        $data = $this->cart($request);
        $parts = $request->validate(PaymentService::PARTS)['parts'] ?? null;

        $payment = $payments->sell($data['items'], $data['coupon'] ?? null, $request->user(), $parts);

        return response()->json([
            'payment' => $payment->only(['id', 'status', 'detail', 'amount', 'method']),
            'sale' => $payment->sale->only(['id', 'folio', 'total']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function cart(Request $request): array
    {
        return $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'coupon' => ['nullable', 'string', 'max:40'],
        ]);
    }
}
