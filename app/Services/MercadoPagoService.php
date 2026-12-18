<?php

namespace App\Services;

use App\Models\Payment;
use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cliente de la API de Mercado Pago: Checkout Pro (sitio) y Orders (terminal Point).
 */
class MercadoPagoService
{
    private const BASE = 'https://api.mercadopago.com';

    public function __construct(private Settings $settings) {}

    public function onlineReady(): bool
    {
        return $this->settings->get('mp_access_token') !== '';
    }

    public function pointReady(): bool
    {
        return $this->pointToken() !== '' && $this->settings->get('point_terminal_id') !== '';
    }

    /* ---------- Pagos en línea ---------- */

    /** Crea la página de pago y devuelve su dirección. */
    public function checkout(Payment $payment): string
    {
        $reservation = $payment->reservation;
        $return = route('reservations.public', $reservation->token);
        $secure = str_starts_with($return, 'https://');

        $data = $this->json($this->online()->withHeader('X-Idempotency-Key', $payment->external_reference)->post('/checkout/preferences', [
            'items' => [[
                'id' => $reservation->code,
                'title' => "Reservación {$reservation->code}",
                'quantity' => 1,
                'currency_id' => 'MXN',
                'unit_price' => $payment->amount,
            ]],
            'payer' => array_filter(['name' => $reservation->contact_name, 'email' => $reservation->contact_email]),
            'external_reference' => $payment->external_reference,
            'back_urls' => ['success' => $return, 'pending' => $return, 'failure' => $return],
            // Mercado Pago solo acepta regreso automático y avisos hacia sitios https.
            ...($secure ? ['auto_return' => 'approved', 'notification_url' => route('webhooks.mercadopago').'?source_news=webhooks'] : []),
            // Se aprueba o rechaza al momento: nada de fichas de OXXO, porque el lugar se aparta por minutos.
            'binary_mode' => true,
            'payment_methods' => ['excluded_payment_types' => [['id' => 'ticket'], ['id' => 'atm']]],
            ...($reservation->expires_at ? [
                'expires' => true,
                'expiration_date_to' => $reservation->expires_at->format('Y-m-d\TH:i:s.vP'),
            ] : []),
        ]));

        return $data['init_point'] ?? throw new RuntimeException('Mercado Pago no devolvió la página de pago.');
    }

    /** @return array<string, mixed> */
    public function payment(string $id): array
    {
        return $this->json($this->online()->get("/v1/payments/$id"));
    }

    /** @return array<int, array<string, mixed>> */
    public function paymentsByReference(string $reference): array
    {
        return $this->json($this->online()->get('/v1/payments/search', [
            'external_reference' => $reference, 'sort' => 'date_created', 'criteria' => 'desc',
        ]))['results'] ?? [];
    }

    public function refundPayment(Payment $payment): void
    {
        $this->json($this->online()
            ->withHeader('X-Idempotency-Key', "refund-{$payment->external_reference}")
            ->post("/v1/payments/{$payment->mp_payment_id}/refunds", (object) []));
    }

    /* ---------- Terminal Point ---------- */

    /** @return array<int, array<string, mixed>> */
    public function terminals(): array
    {
        return $this->json($this->point()->get('/terminals/v1/list', ['limit' => 50]))['data']['terminals'] ?? [];
    }

    /** Pone la terminal en modo integrado (PDV) para que reciba los cobros del sistema. */
    public function enableTerminal(string $id): void
    {
        $this->json($this->point()->patch('/terminals/v1/setup', [
            'terminals' => [['id' => $id, 'operating_mode' => 'PDV']],
        ]));
    }

    /**
     * Manda el cobro a la terminal. Repetirlo con la misma referencia no cobra dos veces.
     *
     * @return array<string, mixed>
     */
    public function createOrder(Payment $payment, string $description): array
    {
        return $this->json($this->point()->withHeader('X-Idempotency-Key', $payment->external_reference)->post('/v1/orders', [
            'type' => 'point',
            'external_reference' => $payment->external_reference,
            'description' => Str::limit($description, 140, ''),
            'expiration_time' => 'PT5M',
            'transactions' => ['payments' => [['amount' => number_format($payment->amount, 2, '.', '')]]],
            'config' => ['point' => [
                'terminal_id' => $this->settings->get('point_terminal_id'),
                'print_on_terminal' => 'no_ticket',
            ]],
        ]));
    }

    /** @return array<string, mixed> */
    public function order(string $id): array
    {
        return $this->json($this->point()->get("/v1/orders/$id"));
    }

    public function cancelOrder(Payment $payment): void
    {
        $this->json($this->point()
            ->withHeaders([
                'X-Idempotency-Key' => "cancel-{$payment->external_reference}",
                'x-allow-cancelable-status' => 'at_terminal',
            ])
            ->post("/v1/orders/{$payment->mp_order_id}/cancel"));
    }

    public function refundOrder(Payment $payment): void
    {
        $this->json($this->point()
            ->withHeader('X-Idempotency-Key', "refund-{$payment->external_reference}")
            ->post("/v1/orders/{$payment->mp_order_id}/refund"));
    }

    /* ---------- Avisos ---------- */

    /**
     * Valida la firma x-signature. Si aún no se capturan las claves secretas se deja pasar:
     * el aviso nunca aprueba nada por sí solo, siempre se consulta el pago en la API.
     */
    public function validSignature(Request $request): bool
    {
        $secrets = array_filter([$this->settings->get('mp_webhook_secret'), $this->settings->get('point_webhook_secret')]);

        if ($secrets === []) {
            return true;
        }

        $parts = [];

        foreach (explode(',', (string) $request->header('x-signature')) as $piece) {
            [$key, $value] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$key] = $value;
        }

        // PHP convierte "data.id" de la dirección en "data_id".
        $id = strtolower((string) ($request->query('data_id') ?? $request->input('data.id')));
        $requestId = (string) $request->header('x-request-id');
        $manifest = "id:$id;".($requestId !== '' ? "request-id:$requestId;" : '').'ts:'.($parts['ts'] ?? '').';';

        foreach ($secrets as $secret) {
            if (hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1'] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /* ------------------------------------------------------------------ */

    private function online(): PendingRequest
    {
        return $this->client($this->settings->get('mp_access_token'));
    }

    private function point(): PendingRequest
    {
        return $this->client($this->pointToken());
    }

    /** Point puede vivir en otra aplicación de Mercado Pago; si no se captura su token se usa el mismo. */
    private function pointToken(): string
    {
        return $this->settings->get('point_access_token') ?: $this->settings->get('mp_access_token');
    }

    private function client(string $token): PendingRequest
    {
        if ($token === '') {
            throw new RuntimeException('Falta capturar las credenciales de Mercado Pago en Configuración.');
        }

        return Http::baseUrl(self::BASE)->withToken($token)->acceptJson()->asJson()->connectTimeout(8)->timeout(20);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws RuntimeException|ConnectionException
     */
    private function json(Response $response): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        logger()->warning('Mercado Pago respondió con error', ['status' => $response->status(), 'body' => Str::limit($response->body(), 1000)]);

        $detail = $response->json('errors.0.message') ?? $response->json('message') ?? "código {$response->status()}";

        throw new RuntimeException('Mercado Pago: '.(is_string($detail) ? $detail : 'solicitud rechazada'), $response->status());
    }
}
