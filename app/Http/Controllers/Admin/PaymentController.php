<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PaymentController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'method' => ['nullable', 'string', 'max:20'],
        ]);
        $filters['from'] ??= today()->toDateString();
        $filters['to'] ??= today()->toDateString();

        $query = Payment::query()->whereIn('status', ['approved', 'refunded'])
            ->whereDate('paid_at', '>=', $filters['from'])->whereDate('paid_at', '<=', $filters['to'])
            ->when($filters['method'] ?? null, fn ($q, $m) => $q->where('method', $m));

        return Inertia::render('admin/Payments', [
            'payments' => (clone $query)->with(['reservation:id,code,contact_name', 'sale:id,folio', 'user:id,name'])
                ->latest('paid_at')->paginate(20)->withQueryString(),
            'totals' => (clone $query)->where('status', 'approved')->selectRaw('method, COUNT(*) as n, SUM(amount) as total')->groupBy('method')->toBase()->get(),
            'methods' => Payment::METHODS,
            'filters' => $filters,
        ]);
    }

    /** La pantalla de cobro lo consulta cada pocos segundos mientras la terminal trabaja. */
    public function sync(Payment $payment, PaymentService $payments): JsonResponse
    {
        return $this->respond(fn () => $payments->sync($payment), $payment);
    }

    public function cancelPoint(Payment $payment, PaymentService $payments): JsonResponse
    {
        abort_unless($payment->method === 'point', 404);

        return $this->respond(fn () => $payments->cancelPoint($payment), $payment);
    }

    public function refund(Payment $payment, PaymentService $payments): RedirectResponse
    {
        try {
            $payments->refund($payment);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['payment' => 'No se pudo devolver: '.$e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pago devuelto.']);

        return back();
    }

    private function respond(callable $action, Payment $payment): JsonResponse
    {
        $error = null;

        try {
            $action();
        } catch (Throwable $e) {
            report($e);
            $error = $e->getMessage();
        }

        return response()->json([...$payment->refresh()->only(['id', 'status', 'detail']), 'error' => $error]);
    }
}
