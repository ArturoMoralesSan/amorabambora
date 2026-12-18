<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\BookingService;
use App\Services\MercadoPagoService;
use App\Services\PaymentService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Reservar y pagar desde el sitio, sin crear cuenta.
 */
class BookingController extends Controller
{
    public function create(Settings $settings, MercadoPagoService $mp): Response
    {
        return Inertia::render('site/Booking', [
            'banners' => Banner::forPage('booking'),
            'booking' => self::options($settings),
            'paymentsReady' => $mp->onlineReady(),
        ]);
    }

    /**
     * Lo que necesita el formulario de reservación (sitio y panel).
     *
     * @return array<string, mixed>
     */
    public static function options(Settings $settings): array
    {
        return [
            'services' => Service::query()->active()->with('prices')->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Service $s) => $s->only(['id', 'category', 'name', 'description', 'sessions'])
                    + ['prices' => $s->prices->map->only(['size', 'long_hair', 'price'])]),
            'products' => Product::query()->active()->orderBy('category')->orderBy('name')->get()
                ->filter(fn (Product $p) => $p->available(1))->values()
                ->map->only(['id', 'category', 'name', 'price', 'image']),
            'categories' => Service::CATEGORIES,
            'sizes' => Service::SIZES,
            'maxDate' => today()->addDays($settings->int('max_days_ahead'))->toDateString(),
            'holdMinutes' => $settings->int('hold_minutes'),
            'checkin' => $settings->get('checkin_time'),
            'checkout' => $settings->get('checkout_time'),
        ];
    }

    public function availability(Request $request, BookingService $booking): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Service::CATEGORIES))],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to'])->min($from->addDays(62));

        // Solo se dice si está libre u ocupado: ni quién reservó ni cuántos lugares quedan.
        $days = collect($booking->availability($data['category'], $from, $to))->map(function ($free, string $date) use ($booking, $data) {
            $hours = is_array($free) ? array_map(fn (int $n) => $n > 0, $free) : null;

            return [
                'status' => match (true) {
                    $hours === [] || ! $booking->isOpen($data['category'], $date) => 'closed',
                    $hours !== null ? in_array(true, $hours, true) : $free > 0 => 'free',
                    default => 'full',
                },
                ...($hours !== null ? ['hours' => $hours] : []),
            ];
        });

        return response()->json($days);
    }

    public function quote(Request $request, BookingService $booking): JsonResponse
    {
        $quote = $booking->quote($request->validate(BookingService::rules(false)));

        return response()->json([
            ...$quote,
            'lines' => array_map(fn ($l) => collect($l)->except('slots'), $quote['lines']),
            'coupon' => $quote['coupon']?->code,
        ]);
    }

    /** Aparta el lugar y manda a pagar el total en Mercado Pago. */
    public function store(Request $request, BookingService $booking, PaymentService $payments, MercadoPagoService $mp): JsonResponse
    {
        $data = $request->validate(BookingService::rules());

        if (! $mp->onlineReady()) {
            throw ValidationException::withMessages(['payment' => 'El pago en línea aún no está disponible. Escríbenos para apartar tu lugar.']);
        }

        $reservation = $booking->create($data, 'web');
        $url = route('reservations.public', $reservation->token);

        if ($reservation->status === 'pending') {
            try {
                $url = $payments->checkoutUrl($reservation);
            } catch (Throwable $e) {
                report($e); // El lugar ya quedó apartado: desde su página puede volver a intentar el pago.
            }
        }

        return response()->json(['url' => $url]);
    }

    public function show(Request $request, string $token, PaymentService $payments): Response
    {
        $reservation = $this->find($token);

        // Al volver de Mercado Pago se consulta el pago, por si el aviso aún no llega.
        if ($request->hasAny(['payment_id', 'collection_id', 'preference_id'])) {
            $this->check($reservation, $payments);
        }

        Reservation::expireStale();
        $reservation->refresh()->load('items.slots');

        return Inertia::render('site/Reservation', [
            'reservation' => [
                ...$reservation->only(['code', 'token', 'status', 'contact_name', 'subtotal', 'discount', 'coupon_code', 'coupon_discount', 'total', 'expires_at', 'notes']),
                'status_label' => Reservation::STATUSES[$reservation->status],
                'paid' => $reservation->paid(),
                'items' => $reservation->items->map(fn ($i) => [
                    ...$i->only(['id', 'category', 'description', 'pet_name', 'quantity', 'unit_price', 'discount', 'offer_name', 'total', 'service_id', 'arrival_time']),
                    'starts_on' => $i->starts_on?->toDateString(),
                    'ends_on' => $i->ends_on?->toDateString(),
                    'slots' => $i->slots->map(fn ($s) => ['date' => $s->date->toDateString(), 'time' => $s->time]),
                ]),
            ],
            'returning' => $request->hasAny(['payment_id', 'collection_id', 'preference_id']),
            'checkin' => app(Settings::class)->get('checkin_time'),
            'checkout' => app(Settings::class)->get('checkout_time'),
        ]);
    }

    public function pay(string $token, PaymentService $payments): JsonResponse
    {
        try {
            return response()->json(['url' => $payments->checkoutUrl($this->find($token))]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'No pudimos abrir Mercado Pago. Intenta de nuevo en un momento.'], 503);
        }
    }

    public function status(string $token, PaymentService $payments): JsonResponse
    {
        $reservation = $this->find($token);
        $this->check($reservation, $payments);

        return response()->json(['status' => $reservation->refresh()->status]);
    }

    private function find(string $token): Reservation
    {
        return Reservation::query()->where('token', $token)->firstOrFail();
    }

    private function check(Reservation $reservation, PaymentService $payments): void
    {
        $pending = $reservation->payments()->where('method', 'mercadopago')->where('status', 'pending')->get();

        foreach ($pending as $payment) {
            try {
                $payments->sync($payment);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
