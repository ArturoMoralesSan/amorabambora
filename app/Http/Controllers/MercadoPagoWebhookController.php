<?php

namespace App\Http\Controllers;

use App\Services\MercadoPagoService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Avisos de Mercado Pago. El aviso solo trae un número: el estado real se pide a la API.
 */
class MercadoPagoWebhookController extends Controller
{
    public function __invoke(Request $request, MercadoPagoService $mp, PaymentService $payments): Response
    {
        if (! $mp->validSignature($request)) {
            return response('Firma inválida', 401);
        }

        $type = (string) ($request->query('type') ?? $request->input('type'));
        $id = (string) ($request->query('data_id') ?? $request->input('data.id'));

        // El número se usa en la dirección de la API: solo se aceptan letras, dígitos y guiones.
        if (! preg_match('/^[A-Za-z0-9_-]{1,80}$/', $id)) {
            return response('', 200);
        }

        try {
            match ($type) {
                'payment' => $payments->applyPayment($mp->payment($id)),
                'order' => $payments->applyOrder($mp->order($id)),
                default => null,
            };
        } catch (RuntimeException $e) {
            report($e);

            // 404: aviso de prueba o de otra cuenta; repetirlo no sirve. Lo demás, que lo reintente.
            return response('', $e->getCode() === 404 ? 200 : 500);
        }

        return response('', 200);
    }
}
