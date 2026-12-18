<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Cobros: en el sitio con Mercado Pago (Checkout Pro); en el panel con la terminal Point,
 * efectivo, transferencia o una combinación.
 */
class PaymentService
{
    /** Reparto del cobro en mostrador. */
    public const PARTS = [
        'parts' => ['nullable', 'array:cash,transfer,card'],
        'parts.*' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
    ];

    public function __construct(
        private MercadoPagoService $mp,
        private BookingService $booking,
        private SaleService $sales,
    ) {}

    /** Página de Mercado Pago para pagar el total de una reservación. */
    public function checkoutUrl(Reservation $reservation): string
    {
        if ($reservation->status !== 'pending' || ($reservation->expires_at && $reservation->expires_at->isPast())) {
            throw ValidationException::withMessages(['payment' => 'Esta reservación ya no se puede pagar; haz una nueva.']);
        }

        // Si regresa a pagar de nuevo se usa la misma página, para no abrir dos cobros.
        $payment = $reservation->payments()->where('method', 'mercadopago')->where('status', 'pending')->latest('id')->first()
            ?? $this->make(['reservation_id' => $reservation->id, 'method' => 'mercadopago', 'amount' => $reservation->balance()]);

        if (! $payment->checkout_url) {
            $payment->update(['checkout_url' => $this->mp->checkout($payment->load('reservation'))]);
        }

        return $payment->checkout_url;
    }

    /**
     * Cobra una reservación en mostrador (siempre el total pendiente).
     *
     * @param  array<string, mixed>|null  $parts
     */
    public function collect(Reservation $reservation, ?array $parts = null): Payment
    {
        $payment = DB::transaction(function () use ($reservation, $parts) {
            $fresh = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($fresh->status !== 'pending' || $fresh->balance() <= 0) {
                throw ValidationException::withMessages(['payment' => 'Esta reservación ya no tiene saldo pendiente.']);
            }

            if ($fresh->payments()->where('method', 'point')->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['payment' => 'Ya hay un cobro esperando en la terminal.']);
            }

            // Mientras se cobra en mostrador el apartado del sitio ya no debe vencer.
            $fresh->update(['expires_at' => null]);

            return $this->counter(['reservation_id' => $fresh->id], $fresh->balance(), $parts);
        });

        return $this->finish($payment);
    }

    /**
     * Venta de mostrador: registra la venta y la cobra.
     *
     * @param  array<int, array{id: int, quantity: int}>  $items
     * @param  array<string, mixed>|null  $parts
     */
    public function sell(array $items, ?string $coupon, User $user, ?array $parts = null): Payment
    {
        // Venta y cobro se guardan juntos; si el cobro no procede, no queda la venta a medias.
        $payment = DB::transaction(function () use ($items, $coupon, $user, $parts) {
            $sale = $this->sales->create($items, $coupon, $user);

            return $this->counter(['sale_id' => $sale->id], $sale->total, $parts);
        });

        return $this->finish($payment);
    }

    /** Pregunta a Mercado Pago cómo va un cobro pendiente. */
    public function sync(Payment $payment): Payment
    {
        if ($payment->status !== 'pending') {
            return $payment;
        }

        if ($payment->method === 'point') {
            // Sin número de orden: el envío falló a medias. Se reintenta con la misma referencia (no duplica).
            $payment->mp_order_id
                ? $this->applyOrder($this->mp->order($payment->mp_order_id))
                : $this->sendToTerminal($payment);
        }

        if ($payment->method === 'mercadopago') {
            foreach ($this->mp->paymentsByReference($payment->external_reference) as $data) {
                $this->applyPayment($data);
            }
        }

        return $payment->refresh();
    }

    /** Cancela un cobro que sigue esperando en la terminal. */
    public function cancelPoint(Payment $payment): Payment
    {
        $payment = $this->sync($payment);

        if ($payment->status !== 'pending' || ! $payment->mp_order_id) {
            return $payment;
        }

        try {
            $this->mp->cancelOrder($payment);
        } catch (RuntimeException $e) {
            // Quizá justo se estaba pagando: la respuesta real la da la consulta de abajo.
            $payment = $this->sync($payment);

            if ($payment->status === 'pending') {
                throw new RuntimeException('La terminal ya está procesando el cobro; cancélalo desde la terminal.');
            }

            return $payment;
        }

        return $this->sync($payment);
    }

    /**
     * Pago de Checkout Pro, tal como lo devuelve la API.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyPayment(array $data): void
    {
        $payment = Payment::query()->where('external_reference', $data['external_reference'] ?? '')->where('method', 'mercadopago')->first();

        if (! $payment) {
            return;
        }

        $id = (string) $data['id'];

        match ($data['status'] ?? '') {
            'approved' => $this->approve($payment, (float) ($data['transaction_amount'] ?? 0), $id, $data['payment_method_id'] ?? null, $data['currency_id'] ?? 'MXN'),
            'refunded', 'charged_back' => $payment->mp_payment_id === $id ? $this->markRefunded($payment) : null,
            // Un rechazo no cierra el cobro: el cliente puede intentar con otra tarjeta en la misma página.
            default => null,
        };
    }

    /**
     * Orden de la terminal Point, tal como la devuelve la API.
     *
     * @param  array<string, mixed>  $order
     */
    public function applyOrder(array $order): void
    {
        $payment = Payment::query()->where('external_reference', $order['external_reference'] ?? '')->where('method', 'point')->first();

        if (! $payment) {
            return;
        }

        if (! $payment->mp_order_id && isset($order['id'])) {
            $payment->update(['mp_order_id' => $order['id']]);
        }

        $transaction = $order['transactions']['payments'][0] ?? [];

        match ($order['status'] ?? '') {
            'processed' => $this->approve(
                $payment,
                (float) ($transaction['paid_amount'] ?? $transaction['amount'] ?? 0),
                (string) ($transaction['id'] ?? $order['id']),
                $transaction['payment_method']['id'] ?? null,
            ),
            'failed' => $this->close($payment, 'Pago rechazado en la terminal'),
            'expired' => $this->close($payment, 'Se agotó el tiempo en la terminal'),
            'canceled', 'cancelled' => $this->close($payment, 'Cobro cancelado'),
            'refunded' => $this->markRefunded($payment),
            default => null,
        };
    }

    /** Devuelve el dinero de un pago aprobado. */
    public function refund(Payment $payment): void
    {
        if ($payment->status !== 'approved') {
            throw ValidationException::withMessages(['payment' => 'Solo se pueden devolver pagos aprobados.']);
        }

        // Una venta se devuelve completa. Primero la tarjeta, que es la que puede fallar;
        // el efectivo y la transferencia los entrega el personal.
        $payments = $payment->sale
            ? $payment->sale->payments()->where('status', 'approved')->get()->sortBy(fn (Payment $p) => $p->method === 'point' ? 0 : 1)
            : collect([$payment]);

        foreach ($payments as $item) {
            match ($item->method) {
                'mercadopago' => $this->mp->refundPayment($item),
                'point' => $this->mp->refundOrder($item),
                default => null,
            };

            $this->markRefunded($item);
        }
    }

    /* ------------------------------------------------------------------ */

    /**
     * Registra el cobro de mostrador, en una o varias formas de pago que juntas cubren el total.
     * Si una parte va con tarjeta, lo demás queda en espera hasta que la terminal apruebe.
     *
     * @param  array<string, mixed>  $owner
     * @param  array<string, mixed>|null  $parts  cash, transfer y card; sin él, todo con tarjeta
     */
    private function counter(array $owner, float $amount, ?array $parts): Payment
    {
        $cash = round((float) ($parts['cash'] ?? 0), 2);
        $transfer = round((float) ($parts['transfer'] ?? 0), 2);
        $card = $parts === null ? $amount : round((float) ($parts['card'] ?? 0), 2);

        if (abs($cash + $transfer + $card - $amount) > 0.009) {
            throw ValidationException::withMessages(['payment' => sprintf('Los pagos suman $%s y el total es $%s.', number_format($cash + $transfer + $card, 2), number_format($amount, 2))]);
        }

        if ($card > 0 && ! $this->mp->pointReady()) {
            throw ValidationException::withMessages(['payment' => 'Falta conectar la terminal Point en Configuración.']);
        }

        // Un cupón puede dejar el total en cero: no hay nada que cobrar, pero queda registrado.
        $methods = $amount > 0 ? array_filter(['point' => $card, 'cash' => $cash, 'transfer' => $transfer], fn ($v) => $v > 0) : ['free' => 0];
        $state = $card > 0 ? [] : ['status' => 'approved', 'paid_at' => now()];
        $lead = null;

        foreach ($methods as $method => $value) {
            $payment = $this->make([...$owner, 'method' => $method, 'amount' => $value, 'user_id' => auth()->id(), ...$state]);
            $lead ??= $payment;
        }

        return $lead;
    }

    private function finish(Payment $payment): Payment
    {
        $payment->method === 'point'
            ? $this->sendToTerminal($payment)
            : $this->approve($payment, $payment->amount, null, null);

        return $payment->refresh();
    }

    /** Efectivo y transferencia que esperan a que la terminal apruebe su parte. */
    private function companions(Payment $payment): Builder
    {
        $owner = $payment->sale_id ? 'sale_id' : 'reservation_id';

        return Payment::query()->where($owner, $payment->getAttribute($owner))
            ->whereIn('method', ['cash', 'transfer'])->where('status', 'pending');
    }

    private function sendToTerminal(Payment $payment): void
    {
        $label = $payment->reservation ? "Reservación {$payment->reservation->code}" : "Venta {$payment->sale?->folio}";

        try {
            $this->applyOrder($this->mp->createOrder($payment, $label));
        } catch (ConnectionException) {
            // No sabemos si llegó: queda pendiente y la pantalla de cobro lo vuelve a consultar.
        } catch (RuntimeException $e) {
            // 5xx es igual de dudoso; un 4xx sí es un rechazo definitivo.
            if ($e->getCode() < 500) {
                $this->close($payment, Str::limit($e->getMessage(), 110));
            }
        }
    }

    /** @param  array<string, mixed>  $data */
    private function make(array $data): Payment
    {
        return Payment::query()->create(['status' => 'pending', ...$data, 'external_reference' => 'AB'.Str::ulid()]);
    }

    private function approve(Payment $payment, float $paid, ?string $mpId, ?string $detail, string $currency = 'MXN'): void
    {
        $result = DB::transaction(function () use ($payment, $paid, $mpId, $detail, $currency) {
            $fresh = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($currency !== 'MXN' || $paid + 0.009 < $fresh->amount) {
                logger()->error('Pago con importe distinto al esperado', ['payment' => $fresh->id, 'paid' => $paid, 'currency' => $currency]);

                return 'mismatch';
            }

            if ($fresh->status === 'approved') {
                return $mpId && $fresh->mp_payment_id !== $mpId ? 'duplicate' : 'same';
            }

            if ($fresh->status === 'refunded') {
                return 'same';
            }

            $fresh->update(['status' => 'approved', 'mp_payment_id' => $mpId, 'detail' => $detail, 'paid_at' => now()]);

            if ($fresh->method === 'point') {
                $this->companions($fresh)->update(['status' => 'approved', 'paid_at' => now()]);
            }

            return 'approved';
        });

        $payment->refresh();

        if ($result === 'mismatch' || $result === 'duplicate') {
            $this->flag($payment, $result === 'duplicate' ? 'Posible pago doble' : 'Pago con importe distinto', "Revisa en Mercado Pago el movimiento $mpId.");

            return;
        }

        // También cuando ya estaba aprobado: si algo se interrumpió antes de confirmar, aquí se completa.
        if ($payment->reservation) {
            $reservation = $payment->reservation->refresh();
            $extra = $result === 'approved' && $reservation->paid() - $reservation->total > 0.009;

            if (in_array($reservation->status, ['pending', 'expired'], true) || $result === 'approved') {
                $this->booking->confirm($reservation);
            }

            if ($extra) {
                $this->flag($payment, 'Posible pago doble', 'La reservación recibió más de su total.');
            }

            // La terminal aprobó tarde, cuando el resto del cobro combinado ya se había cancelado.
            if ($result === 'approved' && $reservation->balance() > 0) {
                $this->flag($payment, 'Pago incompleto', 'Se aprobó la tarjeta, pero falta el resto del total.');
            }
        }

        if ($payment->sale) {
            $this->sales->complete($payment->sale);

            if ($result === 'approved' && $payment->sale->status === 'cancelled') {
                $this->flag($payment, 'Pago en venta cancelada', 'La terminal aprobó el cobro después de cancelarse; devuélvelo.');
            }
        }
    }

    private function close(Payment $payment, string $detail): void
    {
        $closed = Payment::query()->whereKey($payment->id)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'detail' => $detail, 'updated_at' => now()]);

        if ($closed && $payment->method === 'point') {
            $this->companions($payment)->update(['status' => 'cancelled', 'detail' => 'No se cobró: la tarjeta no pasó']);
        }

        if ($closed && $payment->sale) {
            $this->sales->cancel($payment->sale, $detail);
        }
    }

    private function markRefunded(Payment $payment): void
    {
        $done = Payment::query()->whereKey($payment->id)->where('status', 'approved')
            ->update(['status' => 'refunded', 'refunded_at' => now(), 'updated_at' => now()]);

        $payment->refresh();

        if (! $done) {
            return;
        }

        if ($payment->sale) {
            $this->sales->cancel($payment->sale, 'Pago devuelto');
        }

        // Si se devolvió desde Mercado Pago y la reservación sigue en pie, alguien debe decidir.
        if ($payment->reservation && $payment->reservation->status === 'confirmed' && $payment->reservation->balance() > 0) {
            $this->flag($payment, 'Reservación sin pago', 'Se devolvió el pago de una reservación vigente.');
        }
    }

    private function flag(Payment $payment, string $title, string $message): void
    {
        $payment->reservation?->update(['needs_attention' => true]);

        $owner = $payment->reservation?->code ?? $payment->sale?->folio;
        $url = $payment->reservation_id ? "/admin/reservations/{$payment->reservation_id}" : "/admin/sales/{$payment->sale_id}";

        Notify::staff('payments.refund', $title, "$owner · $message", $url);
    }
}
