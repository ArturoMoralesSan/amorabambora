<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\ReservationSlot;
use App\Models\Service;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgendaController extends Controller
{
    public function __invoke(Request $request, BookingService $booking): Response
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        Reservation::expireStale();

        $start = CarbonImmutable::parse($request->query('date') ?: today())->startOfWeek(CarbonImmutable::MONDAY);

        return Inertia::render('admin/reservations/Agenda', [
            'start' => $start->toDateString(),
            'days' => collect(range(0, 6))->map(fn ($i) => $start->addDays($i))->map(fn ($day) => [
                'date' => $day->toDateString(),
                'entries' => self::day($day),
            ]),
            'free' => [
                'hotel' => $booking->availability('hotel', $start, $start->addDays(6)),
                'daycare' => $booking->availability('daycare', $start, $start->addDays(6)),
            ],
        ]);
    }

    /**
     * Mascotas que hay que atender ese día.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function day(CarbonImmutable $day): array
    {
        return ReservationSlot::query()
            ->whereDate('date', $day->toDateString())
            ->whereHas('reservation', fn ($q) => $q->occupying())
            ->with(['reservation:id,code,status,contact_name,contact_phone,needs_attention', 'item'])
            ->orderByRaw("CASE category WHEN 'grooming' THEN 0 WHEN 'daycare' THEN 1 ELSE 2 END")->orderBy('time')
            ->get()
            ->map(fn (ReservationSlot $s) => [
                'id' => $s->id,
                'reservation_id' => $s->reservation_id,
                'code' => $s->reservation->code,
                'status' => $s->reservation->status,
                'status_label' => Reservation::STATUSES[$s->reservation->status],
                'contact' => $s->reservation->contact_name,
                'phone' => $s->reservation->contact_phone,
                'category' => $s->category,
                'category_label' => Service::CATEGORIES[$s->category] ?? $s->category,
                'time' => $s->time,
                'service' => $s->item->description,
                'pet' => $s->item->pet_name,
                'size' => Service::SIZES[$s->item->size] ?? $s->item->size,
                'arrival' => $s->category === 'hotel' && $s->item->starts_on?->isSameDay($day),
                'arrival_time' => $s->item->arrival_time,
            ])->all();
    }
}
