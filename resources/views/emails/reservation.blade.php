@extends('emails.layout')

@section('title', 'Reservación confirmada')

@section('content')
    <h1 style="margin:0 0 12px;font-size:22px;color:#4e3c57;">¡Reservación confirmada!</h1>
    <p>Hola {{ $reservation->contact_name }}: recibimos tu pago. Este es tu código:</p>
    <p style="font-size:26px;font-weight:bold;letter-spacing:2px;color:#80516a;margin:10px 0 18px;">{{ $reservation->code }}</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
        @foreach ($items as $item)
            <tr>
                <td style="padding:10px 0;border-top:1px solid #eee6da;">
                    <strong>{{ $item->service_id ? $item->description : $item->quantity.' × '.$item->description }}</strong>@if ($item->pet_name) · {{ $item->pet_name }}@endif
                    <br><span style="color:#6d6473;">
                        @if ($item->category === 'hotel' && $item->starts_on)
                            Entrada {{ $item->starts_on->format('d/m/Y') }} {{ $item->arrival_time ?? $checkin }} · Salida {{ $item->ends_on->format('d/m/Y') }} {{ $checkout }}
                        @else
                            {{ $item->slots->map(fn ($s) => $s->date->format('d/m/Y').($s->time ? ' '.$s->time : ''))->join(' · ') }}
                        @endif
                    </span>
                </td>
                <td align="right" valign="top" style="padding:10px 0;border-top:1px solid #eee6da;white-space:nowrap;">${{ number_format($item->total, 2) }}</td>
            </tr>
        @endforeach
        @if ($reservation->coupon_discount > 0)
            <tr><td style="padding:8px 0;border-top:1px solid #eee6da;">Cupón {{ $reservation->coupon_code }}</td><td align="right" style="border-top:1px solid #eee6da;">−${{ number_format($reservation->coupon_discount, 2) }}</td></tr>
        @endif
        <tr><td style="padding:12px 0;border-top:2px solid #4e3c57;font-weight:bold;">Total pagado</td><td align="right" style="border-top:2px solid #4e3c57;font-weight:bold;">${{ number_format($reservation->total, 2) }}</td></tr>
    </table>

    <p style="margin:24px 0;">
        <a href="{{ $url }}" style="background:#80516a;color:#ffffff;text-decoration:none;padding:13px 24px;border-radius:10px;font-weight:bold;display:inline-block;">Ver mi reservación</a>
    </p>
    @if ($business['address'])<p style="margin:0;">{{ $business['address'] }}</p>@endif
    @if ($business['phone'])<p style="margin:0;">Tel. {{ $business['phone'] }}</p>@endif
@endsection
