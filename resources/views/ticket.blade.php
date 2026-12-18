<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $sale->folio }}</title>
    <style>
        @page { margin: 4mm; size: 80mm auto; }
        body { width: 72mm; margin: 0 auto; font: 12px/1.4 ui-monospace, Consolas, monospace; color: #000; }
        h1 { margin: 0; font-size: 16px; text-align: center; }
        p { margin: 2px 0; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0; }
        td { padding: 2px 0; vertical-align: top; }
        td:last-child { text-align: right; white-space: nowrap; }
        .line { border-top: 1px dashed #000; }
        .total td { font-size: 15px; font-weight: 700; }
        .void { border: 2px solid #000; padding: 4px; font-weight: 700; }
        @media print { button { display: none; } }
    </style>
</head>
<body>
    <h1>{{ $business['business_name'] }}</h1>
    @if ($business['address'])<p>{{ $business['address'] }}</p>@endif
    @if ($business['phone'])<p>Tel. {{ $business['phone'] }}</p>@endif
    <p>{{ $sale->folio }} · {{ $sale->created_at->format('d/m/Y H:i') }}</p>
    <p>Atendió: {{ $sale->user?->name ?? '—' }}</p>
    @if ($sale->status === 'cancelled')<p class="void">CANCELADA</p>@endif

    <table class="line">
        @foreach ($sale->items as $item)
            <tr>
                <td>{{ $item->quantity }} × {{ $item->description }}@if ($item->discount > 0)<br><small>{{ $item->offer_name }} −${{ number_format($item->discount, 2) }}</small>@endif</td>
                <td>${{ number_format($item->total, 2) }}</td>
            </tr>
        @endforeach
    </table>

    <table class="line">
        @if ($sale->coupon_discount > 0)
            <tr><td>Cupón {{ $sale->coupon_code }}</td><td>−${{ number_format($sale->coupon_discount, 2) }}</td></tr>
        @endif
        <tr class="total"><td>Total</td><td>${{ number_format($sale->total, 2) }}</td></tr>
        @foreach ($sale->payments->whereIn('status', ['approved', 'refunded']) as $payment)
            <tr><td>{{ \App\Models\Payment::METHODS[$payment->method] }}</td><td>${{ number_format($payment->amount, 2) }}</td></tr>
        @endforeach
    </table>

    <p>¡Gracias por consentir a tu mascota!</p>
    <p><button onclick="print()">Imprimir</button></p>
    <script>addEventListener('load', () => print());</script>
</body>
</html>
