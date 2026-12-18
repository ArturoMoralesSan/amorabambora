<?php

namespace App\Services;

use App\Mail\ReservationConfirmed;
use App\Models\Customer;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\ReservationSlot;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Notify;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Reservaciones: cotiza, revisa el cupo, aparta, confirma y cancela.
 */
class BookingService
{
    public function __construct(
        private Settings $settings,
        private PricingService $pricing,
    ) {}

    /**
     * Reglas del formulario (sitio y panel usan el mismo).
     *
     * @return array<string, mixed>
     */
    public static function rules(bool $withContact = true): array
    {
        $contact = $withContact ? [
            'contact.name' => ['required', 'string', 'max:120'],
            'contact.phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+() \-]{10,}$/'],
            'contact.email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] : ['contact.phone' => ['nullable', 'string', 'max:30'], 'contact.email' => ['nullable', 'string', 'max:190']];

        return [
            ...$contact,
            'pets' => ['required', 'array', 'min:1', 'max:8'],
            'pets.*.name' => ['required', 'string', 'max:80'],
            'pets.*.breed' => ['nullable', 'string', 'max:80'],
            'pets.*.size' => ['required', Rule::in(array_keys(Service::SIZES))],
            'pets.*.long_hair' => ['boolean'],
            'pets.*.notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.pet' => ['required', 'integer', 'min:0'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'items.*.ends_on' => ['nullable', 'date_format:Y-m-d'],
            'items.*.arrival_time' => ['nullable', 'date_format:H:i'],
            'items.*.slots' => ['nullable', 'array', 'max:31'],
            'items.*.slots.*.date' => ['required', 'date_format:Y-m-d'],
            'items.*.slots.*.time' => ['nullable', 'date_format:H:i'],
            'products' => ['nullable', 'array', 'max:30'],
            'products.*.id' => ['required', 'integer'],
            'products.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'coupon' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * Calcula precio y revisa cupo. Lanza ValidationException si algo no se puede.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function quote(array $data): array
    {
        $services = Service::query()->active()->with('prices')
            ->whereIn('id', array_column($data['items'], 'service_id'))->get()->keyBy('id');

        $lines = [];

        foreach ($data['items'] as $i => $item) {
            $pet = $data['pets'][$item['pet']] ?? null;
            $service = $services->get($item['service_id']);

            if (! $pet || ! $service) {
                $this->fail("items.$i.service_id", 'Elige la mascota y el servicio.');
            }

            $price = $service->priceFor($pet['size'], (bool) ($pet['long_hair'] ?? false));

            if ($price === null) {
                $this->fail("items.$i.service_id", "{$service->name} no tiene precio para mascotas tamaño ".Service::SIZES[$pet['size']].'.');
            }

            [$slots, $quantity, $from, $to] = $this->schedule($service, $item, $i);

            $lines[] = [
                'service_id' => $service->id,
                'product_id' => null,
                'category' => $service->category,
                'description' => $service->name,
                'pet' => (int) $item['pet'],
                'pet_name' => $pet['name'],
                'size' => $pet['size'],
                'long_hair' => (bool) ($pet['long_hair'] ?? false),
                'quantity' => $quantity,
                'unit_price' => $price,
                'starts_on' => $from,
                'ends_on' => $to,
                'arrival_time' => $service->category === 'hotel' ? ($item['arrival_time'] ?? null) : null,
                'slots' => $slots,
            ];
        }

        $this->checkCapacity($lines);

        foreach ($data['products'] ?? [] as $i => $row) {
            $product = Product::query()->active()->find($row['id']);

            if (! $product || ! $product->available((int) $row['quantity'])) {
                $this->fail("products.$i.quantity", $product ? "Solo quedan {$product->stock} de {$product->name}." : 'Ese producto ya no está disponible.');
            }

            $lines[] = [
                'service_id' => null,
                'product_id' => $product->id,
                'category' => $product->category,
                'description' => $product->name,
                'quantity' => (int) $row['quantity'],
                'unit_price' => $product->price,
                'slots' => [],
            ];
        }

        return $this->pricing->price($lines, $data['coupon'] ?? null, [
            'email' => $data['contact']['email'] ?? null,
            'phone' => self::phone($data['contact']['phone'] ?? null),
        ]);
    }

    /**
     * Crea la reservación y aparta el cupo mientras se paga.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, string $source, ?User $user = null): Reservation
    {
        $reservation = DB::transaction(function () use ($data, $source, $user) {
            $this->lock();

            $quote = $this->quote($data);
            $customer = $this->customer($data['contact']);
            $pets = array_map(fn ($pet) => $this->pet($customer, $pet), $data['pets']);

            $reservation = Reservation::query()->create([
                'code' => $this->code(),
                'token' => Str::random(40),
                'customer_id' => $customer->id,
                'user_id' => $user?->id,
                'source' => $source,
                'status' => 'pending',
                'contact_name' => $data['contact']['name'],
                'contact_phone' => self::phone($data['contact']['phone']),
                'contact_email' => $data['contact']['email'] ?? null,
                'subtotal' => $quote['subtotal'],
                'discount' => $quote['discount'],
                'coupon_id' => $quote['coupon']?->id,
                'coupon_code' => $quote['coupon']?->code,
                'coupon_discount' => $quote['coupon_discount'],
                'total' => $quote['total'],
                'notes' => $data['notes'] ?? null,
                'starts_on' => collect($quote['lines'])->pluck('starts_on')->filter()->min(),
                // Desde el sitio solo se aparta un rato; desde el panel, hasta que se cobre o cancele.
                'expires_at' => $source === 'web' ? now()->addMinutes(max(10, $this->settings->int('hold_minutes'))) : null,
            ]);

            foreach ($quote['lines'] as $line) {
                $item = $reservation->items()->create([
                    ...$line,
                    'pet_id' => isset($line['pet']) ? $pets[$line['pet']]->id : null,
                ]);

                foreach ($line['slots'] as $slot) {
                    $item->slots()->create([...$slot, 'reservation_id' => $reservation->id, 'category' => $line['category']]);
                }
            }

            return $reservation;
        });

        // Un cupón del 100 % deja el total en cero: no hay nada que cobrar.
        if ($reservation->total <= 0) {
            $this->confirm($reservation);
        }

        return $reservation->refresh();
    }

    /** Confirma una reservación ya pagada. Se puede llamar varias veces sin repetir efectos. */
    public function confirm(Reservation $reservation): void
    {
        $confirmed = DB::transaction(function () use ($reservation) {
            $this->lock();
            $fresh = Reservation::query()->lockForUpdate()->with('items')->findOrFail($reservation->id);

            if (! in_array($fresh->status, ['pending', 'expired', 'cancelled'], true) || $fresh->balance() > 0) {
                return false;
            }

            // Pagó cuando el apartado ya había vencido: se respeta el pago, pero se avisa si ya no había lugar.
            $late = $fresh->status !== 'pending' || ($fresh->expires_at && $fresh->expires_at->isPast());
            $attention = $fresh->status === 'cancelled' || ($late && $this->overbooked($fresh));

            foreach ($fresh->items->whereNotNull('product_id') as $item) {
                $product = Product::query()->lockForUpdate()->find($item->product_id);

                if ($product) {
                    $attention = $attention || ! $product->available($item->quantity);
                    StockMovement::record($product, 'sale', -$item->quantity, "Reservación {$fresh->code}");
                }
            }

            $fresh->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
                'cancelled_at' => null,
                'stock_applied' => true,
                'needs_attention' => $attention,
            ]);

            return true;
        });

        $reservation->refresh();

        if (! $confirmed) {
            return;
        }

        Notify::staff(
            'reservations.view',
            $reservation->needs_attention ? 'Reservación por revisar' : 'Reservación confirmada',
            "{$reservation->code} · {$reservation->contact_name}".($reservation->needs_attention ? ' · El pago llegó tarde o falta existencia.' : ''),
            "/admin/reservations/{$reservation->id}",
        );

        if ($reservation->contact_email) {
            try {
                Mail::to($reservation->contact_email)->send(new ReservationConfirmed($reservation));
            } catch (Throwable $e) {
                report($e); // Un correo que falla no debe tumbar el pago.
            }
        }
    }

    public function cancel(Reservation $reservation, ?string $reason): void
    {
        DB::transaction(function () use ($reservation, $reason) {
            $fresh = Reservation::query()->lockForUpdate()->with('items')->findOrFail($reservation->id);

            if (in_array($fresh->status, ['cancelled', 'completed'], true)) {
                return;
            }

            if ($fresh->stock_applied) {
                foreach ($fresh->items->whereNotNull('product_id') as $item) {
                    if ($product = Product::query()->lockForUpdate()->find($item->product_id)) {
                        StockMovement::record($product, 'return', $item->quantity, "Cancelación {$fresh->code}");
                    }
                }
            }

            $fresh->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'stock_applied' => false,
                'needs_attention' => false,
            ]);
        });

        $reservation->refresh();
    }

    /**
     * Lugares libres por día (hotel y guardería) o por hora (estética).
     *
     * @return array<string, int|array<string, int>>
     */
    public function availability(string $category, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $capacity = $this->settings->int("{$category}_capacity");
        $used = $this->used($category, $from->toDateString(), $to->toDateString());
        $days = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $open = $this->isOpen($category, $date);

            if ($category !== 'grooming') {
                $days[$date] = $open ? max(0, $capacity - ($used[$date.'|'] ?? 0)) : 0;

                continue;
            }

            $days[$date] = [];

            foreach ($open ? $this->hours() : [] as $time) {
                // Hoy ya no se ofrecen horas pasadas.
                if (CarbonImmutable::parse("$date $time")->isFuture()) {
                    $days[$date][$time] = max(0, $capacity - ($used["$date|$time"] ?? 0));
                }
            }
        }

        return $days;
    }

    /** Lugares ocupados hoy (o el día que se pida). */
    public function occupied(string $category, CarbonImmutable $day): int
    {
        return array_sum($this->used($category, $day->toDateString(), $day->toDateString()));
    }

    /** @return array<int, string> */
    public function hours(): array
    {
        $step = max(15, $this->settings->int('grooming_interval'));
        $time = CarbonImmutable::parse($this->settings->get('grooming_start'));
        $end = CarbonImmutable::parse($this->settings->get('grooming_end'));
        $hours = [];

        // La última cita debe terminar antes de cerrar.
        while ($time->addMinutes($step)->lte($end)) {
            $hours[] = $time->format('H:i');
            $time = $time->addMinutes($step);
        }

        return $hours;
    }

    /** Deja solo los dígitos (últimos 10) para reconocer al mismo cliente. */
    public static function phone(?string $phone): ?string
    {
        $digits = substr(preg_replace('/\D/', '', (string) $phone), -10);

        return $digits === '' ? null : $digits;
    }

    /* ------------------------------------------------------------------ */

    /**
     * @param  array<string, mixed>  $item
     * @return array{0: array<int, array{date: string, time: ?string}>, 1: int, 2: string, 3: string}
     */
    private function schedule(Service $service, array $item, int $i): array
    {
        if ($service->category === 'hotel') {
            $from = CarbonImmutable::parse($item['starts_on'] ?? null ?: $this->fail("items.$i.starts_on", 'Elige la fecha de entrada.'));
            $to = CarbonImmutable::parse($item['ends_on'] ?? null ?: $this->fail("items.$i.ends_on", 'Elige la fecha de salida.'));
            $nights = (int) $from->diffInDays($to, false);

            if ($nights < 1 || $nights > 90) {
                $this->fail("items.$i.ends_on", 'La salida debe ser después de la entrada (máximo 90 noches).');
            }

            $slots = [];

            for ($day = $from; $day->lt($to); $day = $day->addDay()) {
                $slots[] = ['date' => $day->toDateString(), 'time' => null];
            }

            $this->checkDates('hotel', $slots, $i);

            return [$slots, $nights, $from->toDateString(), $to->toDateString()];
        }

        $grooming = $service->category === 'grooming';
        $slots = collect($item['slots'] ?? [])
            ->map(fn ($s) => ['date' => $s['date'], 'time' => $grooming ? ($s['time'] ?? null) : null])
            ->unique(fn ($s) => $s['date'])->sortBy('date')->values();

        if ($slots->isEmpty()) {
            $this->fail("items.$i.slots", $grooming ? 'Elige el día y la hora de la cita.' : 'Elige al menos un día.');
        }

        $span = CarbonImmutable::parse($slots->first()['date'])->diffInDays($slots->last()['date']);
        $this->checkDates($service->category, $slots->all(), $i);

        if ($grooming) {
            if ($slots->contains(fn ($s) => ! in_array($s['time'], $this->hours(), true))) {
                $this->fail("items.$i.slots", 'Elige una hora disponible para cada cita.');
            }

            if ($span > 31) {
                $this->fail("items.$i.slots", 'Las citas de un mismo paquete deben quedar dentro de un mes.');
            }

            return [$slots->all(), $slots->count(), $slots->first()['date'], $slots->last()['date']];
        }

        // Paquete de guardería: se eligen todas sus visitas, dentro de la misma semana.
        if ($service->sessions > 1 && ($slots->count() !== $service->sessions || $span > 6)) {
            $this->fail("items.$i.slots", "Este paquete incluye {$service->sessions} días dentro de la misma semana: elige exactamente {$service->sessions}.");
        }

        return [$slots->all(), $service->sessions > 1 ? 1 : $slots->count(), $slots->first()['date'], $slots->last()['date']];
    }

    /** @param  array<int, array{date: string, time: ?string}>  $slots */
    private function checkDates(string $category, array $slots, int $i): void
    {
        $field = "items.$i.".($category === 'hotel' ? 'starts_on' : 'slots');
        $limit = today()->addDays($this->settings->int('max_days_ahead'))->toDateString();

        foreach ($slots as $slot) {
            $label = CarbonImmutable::parse($slot['date'])->format('d/m/Y');

            if ($slot['date'] < today()->toDateString() || ($slot['time'] && CarbonImmutable::parse("{$slot['date']} {$slot['time']}")->isPast())) {
                $this->fail($field, "El $label ya pasó; elige otra fecha.");
            }

            if ($slot['date'] > $limit) {
                $this->fail($field, 'Solo se puede reservar con '.$this->settings->int('max_days_ahead').' días de anticipación.');
            }

            if (! $this->isOpen($category, $slot['date'])) {
                $this->fail($field, "El $label no hay servicio; elige otro día.");
            }
        }
    }

    /** El hotel recibe todos los días salvo fechas bloqueadas; los demás respetan los días de descanso. */
    public function isOpen(string $category, string $date): bool
    {
        if (in_array($date, $this->settings->list('blocked_dates'), true)) {
            return false;
        }

        return $category === 'hotel'
            || ! in_array((string) CarbonImmutable::parse($date)->dayOfWeek, $this->settings->list('closed_weekdays'), true);
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function checkCapacity(array $lines): void
    {
        $need = [];

        foreach ($lines as $line) {
            foreach ($line['slots'] as $slot) {
                $key = "{$slot['date']}|{$slot['time']}";
                $need[$line['category']][$key] = ($need[$line['category']][$key] ?? 0) + 1;
            }
        }

        foreach ($need as $category => $slots) {
            $dates = array_map(fn ($k) => explode('|', $k)[0], array_keys($slots));
            $used = $this->used($category, min($dates), max($dates));
            $capacity = $this->settings->int("{$category}_capacity");

            foreach ($slots as $key => $count) {
                $free = $capacity - ($used[$key] ?? 0);

                if ($count > $free) {
                    [$date, $time] = explode('|', $key);
                    $when = CarbonImmutable::parse($date)->format('d/m/Y').($time ? " a las $time" : '');

                    $this->fail('items', $free > 0
                        ? 'Para '.Service::CATEGORIES[$category]." el $when solo queda".($free === 1 ? '' : 'n')." $free lugar".($free === 1 ? '' : 'es').'.'
                        : 'Ya no hay lugar en '.Service::CATEGORIES[$category]." el $when; elige otra fecha u hora.");
                }
            }
        }
    }

    private function overbooked(Reservation $reservation): bool
    {
        foreach ($reservation->slots()->get()->groupBy('category') as $category => $slots) {
            $used = $this->used($category, $slots->min('date')->toDateString(), $slots->max('date')->toDateString(), $reservation->id);
            $capacity = $this->settings->int("{$category}_capacity");

            foreach ($slots->groupBy(fn ($s) => $s->date->toDateString()."|{$s->time}") as $key => $own) {
                if (($used[$key] ?? 0) + $own->count() > $capacity) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, int> Ocupados por "fecha|hora" */
    private function used(string $category, string $from, string $to, ?int $except = null): array
    {
        return ReservationSlot::query()
            ->where('category', $category)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->whereHas('reservation', fn ($q) => $q->occupying()->when($except, fn ($q) => $q->whereKeyNot($except)))
            ->get(['date', 'time'])
            ->countBy(fn ($s) => $s->date->toDateString()."|{$s->time}")
            ->all();
    }

    /** Candado para que dos personas no tomen el último lugar al mismo tiempo. */
    private function lock(): void
    {
        DB::table('settings')->insertOrIgnore(['key' => 'booking_lock', 'value' => null]);
        DB::table('settings')->where('key', 'booking_lock')->lockForUpdate()->first();
    }

    /** @param  array<string, mixed>  $contact */
    private function customer(array $contact): Customer
    {
        $phone = self::phone($contact['phone']);

        return Customer::query()->where('phone', $phone)->first()
            ?? Customer::query()->create(['name' => $contact['name'], 'phone' => $phone, 'email' => $contact['email'] ?? null]);
    }

    /** @param  array<string, mixed>  $data */
    private function pet(Customer $customer, array $data): Pet
    {
        return $customer->pets()->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->first()
            ?? $customer->pets()->create([
                'name' => $data['name'],
                'breed' => $data['breed'] ?? null,
                'size' => $data['size'],
                'long_hair' => $data['long_hair'] ?? false,
                'notes' => $data['notes'] ?? null,
            ]);
    }

    private function code(): string
    {
        do {
            // Sin letras que se confundan al dictarlas por teléfono.
            $code = 'AB-'.substr(str_shuffle(str_repeat('ABCDEFGHJKMNPQRSTUVWXYZ23456789', 3)), 0, 6);
        } while (Reservation::query()->where('code', $code)->exists());

        return $code;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
