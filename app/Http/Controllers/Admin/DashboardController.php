<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Reservation;
use App\Services\BookingService;
use App\Services\MercadoPagoService;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, BookingService $booking, MercadoPagoService $mp, Settings $settings): Response
    {
        Reservation::expireStale();
        $today = today()->toImmutable();
        $user = $request->user();

        $occupied = function (string $category) use ($booking, $settings, $today) {
            $capacity = $settings->int("{$category}_capacity");

            return ['capacity' => $capacity, 'used' => $booking->occupied($category, $today)];
        };

        $paid = fn ($from) => (float) Payment::query()->where('status', 'approved')->where('paid_at', '>=', $from)->sum('amount');

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'hotel' => $occupied('hotel'),
                'daycare' => $occupied('daycare'),
                'income' => $user->can('payments.view') ? [
                    'today' => $paid($today->startOfDay()),
                    'month' => $paid($today->startOfMonth()),
                ] : null,
                'attention' => Reservation::query()->where('needs_attention', true)->count(),
                'pending' => Reservation::query()->where('status', 'pending')->count(),
            ],
            'unpaid' => $user->can('pos.sell') ? $this->unpaid() : [],
            'today' => $user->can('reservations.view') ? AgendaController::day($today) : [],
            'lowStock' => $user->can('inventory.view')
                ? Product::query()->active()->where('track_stock', true)->whereColumn('stock', '<=', 'min_stock')->orderBy('stock')->limit(8)->get(['id', 'name', 'stock'])
                : [],
            'pointReady' => $mp->pointReady(),
        ]);
    }

    /**
     * Reservaciones por cobrar, con el cobro que esté esperando en la terminal.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function unpaid(): Collection
    {
        return Reservation::query()->where('status', 'pending')->with(['payments', 'items:id,reservation_id,pet_name'])
            ->orderBy('starts_on')->orderBy('id')->limit(8)->get()
            ->map(fn (Reservation $r) => [
                ...$r->only(['id', 'code', 'contact_name']),
                'starts_on' => $r->starts_on->toDateString(),
                'pets' => $r->items->pluck('pet_name')->filter()->unique()->join(', '),
                'balance' => $r->balance(),
                'waiting' => $r->payments->first(fn (Payment $p) => $p->method === 'point' && $p->status === 'pending')?->id,
            ]);
    }
}
