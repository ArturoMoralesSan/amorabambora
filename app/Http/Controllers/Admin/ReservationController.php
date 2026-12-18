<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BookingController;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\BookingService;
use App\Services\MercadoPagoService;
use App\Services\PaymentService;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    /** Pasos que se pueden dar a mano; lo demás lo mueve el pago. */
    private const NEXT = ['confirmed' => 'in_progress', 'in_progress' => 'completed'];

    public function index(Request $request): Response
    {
        Reservation::expireStale();

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:20'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return Inertia::render('admin/reservations/Index', [
            'reservations' => Reservation::query()->with('items:id,reservation_id,description,pet_name')
                ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q
                    ->where('code', 'like', "%$s%")->orWhere('contact_name', 'like', "%$s%")->orWhere('contact_phone', 'like', "%$s%")
                    ->orWhereHas('items', fn ($q) => $q->where('pet_name', 'like', "%$s%"))))
                ->when($filters['status'] ?? null, fn ($q, $s) => $s === 'attention' ? $q->where('needs_attention', true) : $q->where('status', $s))
                ->when($filters['date'] ?? null, fn ($q, $d) => $q->whereHas('slots', fn ($q) => $q->whereDate('date', $d)))
                ->latest('id')->paginate(15)->withQueryString()
                ->through(fn (Reservation $r) => [
                    ...$r->only(['id', 'code', 'status', 'contact_name', 'contact_phone', 'total', 'source', 'needs_attention', 'created_at']),
                    'starts_on' => $r->starts_on->toDateString(),
                    'pets' => $r->items->pluck('pet_name')->filter()->unique()->join(', '),
                    'services' => $r->items->pluck('description')->unique()->join(', '),
                ]),
            'filters' => (object) $filters,
            'statuses' => [...Reservation::STATUSES, 'attention' => 'Por revisar'],
        ]);
    }

    public function create(Settings $settings, MercadoPagoService $mp): Response
    {
        return Inertia::render('admin/reservations/Create', [
            'booking' => BookingController::options($settings),
            'pointReady' => $mp->pointReady(),
        ]);
    }

    public function store(Request $request, BookingService $booking, PaymentService $payments): RedirectResponse
    {
        $reservation = $booking->create($request->validate(BookingService::rules()), 'admin', $request->user());
        $toast = ['type' => 'success', 'message' => "Reservación {$reservation->code} creada. Cóbrala para confirmarla."];

        if ($request->boolean('charge') && $request->user()->can('pos.sell')) {
            $toast = $this->charge($reservation, $payments);
        }

        Inertia::flash('toast', $toast);

        return redirect("/admin/reservations/{$reservation->id}");
    }

    /**
     * Cobra la reservación recién creada. Si la terminal falla, la reservación ya quedó
     * guardada: se avisa y se puede reintentar desde su ficha, sin capturarla otra vez.
     *
     * @return array{type: string, message: string}
     */
    private function charge(Reservation $reservation, PaymentService $payments): array
    {
        try {
            $payment = $payments->collect($reservation);
        } catch (ValidationException $e) {
            return ['type' => 'warning', 'message' => "Reservación {$reservation->code} creada, sin cobrar. {$e->getMessage()}"];
        }

        return match ($payment->status) {
            'approved' => ['type' => 'success', 'message' => "Reservación {$reservation->code} creada y pagada."],
            'cancelled' => ['type' => 'warning', 'message' => "Reservación {$reservation->code} creada, sin cobrar. {$payment->detail}"],
            default => ['type' => 'success', 'message' => "Reservación {$reservation->code} creada. El cobro ya está en la terminal."],
        };
    }

    public function show(Reservation $reservation, MercadoPagoService $mp): Response
    {
        Reservation::expireStale();
        $reservation->refresh()->load(['items.slots', 'items.pet', 'payments.user:id,name', 'user:id,name']);

        return Inertia::render('admin/reservations/Show', [
            'reservation' => [
                ...$reservation->toArray(),
                'status_label' => Reservation::STATUSES[$reservation->status],
                'balance' => $reservation->balance(),
                'url' => route('reservations.public', $reservation->token),
                'next' => self::NEXT[$reservation->status] ?? null,
            ],
            'sizes' => Service::SIZES,
            'pointReady' => $mp->pointReady(),
            'onlineReady' => $mp->onlineReady(),
        ]);
    }

    public function advance(Reservation $reservation): RedirectResponse
    {
        $next = self::NEXT[$reservation->status] ?? throw ValidationException::withMessages(['status' => 'Esta reservación no puede avanzar.']);
        $reservation->update(['status' => $next]);

        return back();
    }

    public function notes(Request $request, Reservation $reservation): RedirectResponse
    {
        $reservation->update([
            ...$request->validate(['internal_notes' => ['nullable', 'string', 'max:2000']]),
            'needs_attention' => $request->boolean('needs_attention'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Notas guardadas.']);

        return back();
    }

    /** Cobro en mostrador: tarjeta con la Point, efectivo, transferencia o combinado. */
    public function collect(Request $request, Reservation $reservation, PaymentService $payments): RedirectResponse
    {
        $payment = $payments->collect($reservation, $request->validate(PaymentService::PARTS)['parts'] ?? null);

        if ($payment->status === 'cancelled') {
            throw ValidationException::withMessages(['payment' => $payment->detail ?? 'No se pudo cobrar.']);
        }

        if ($payment->status === 'approved') {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Pago registrado. La reservación quedó confirmada.']);
        }

        return back();
    }

    public function cancel(Request $request, Reservation $reservation, BookingService $booking): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        if ($reservation->payments()->where('method', 'point')->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['payment' => 'Hay un cobro en la terminal; cancélalo primero.']);
        }

        $booking->cancel($reservation, $data['reason'] ?? null);
        $paid = $reservation->paid() > 0;

        Inertia::flash('toast', [
            'type' => $paid ? 'warning' : 'success',
            'message' => $paid ? 'Reservación cancelada. El pago no se ha devuelto: hazlo desde la lista de pagos.' : 'Reservación cancelada.',
        ]);

        return back();
    }

    /** Busca un cliente por teléfono o nombre para llenar el formulario. */
    public function customers(Request $request): Collection
    {
        $search = trim((string) $request->query('q'));

        return Customer::query()->with('pets')
            ->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('phone', 'like', "%$search%"))
            ->orderBy('name')->limit(8)->get();
    }
}
