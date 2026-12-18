<?php

namespace App\Mail;

use App\Models\Reservation;
use App\Support\Settings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ReservationConfirmed extends Mailable
{
    public function __construct(public Reservation $reservation) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Reservación confirmada {$this->reservation->code} | AmoraBambora");
    }

    public function content(): Content
    {
        $settings = app(Settings::class);

        return new Content(view: 'emails.reservation', with: [
            'items' => $this->reservation->items()->with('slots')->get(),
            'business' => $settings->public(),
            'checkin' => $settings->get('checkin_time'),
            'checkout' => $settings->get('checkout_time'),
            'url' => route('reservations.public', $this->reservation->token),
        ]);
    }
}
