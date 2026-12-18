<?php

namespace Tests\Feature;

use App\Mail\ReservationConfirmed;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\User;
use App\Services\PaymentService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Lunes a las 8 am, para que las fechas siempre caigan igual.
        $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        Http::preventStrayRequests();
    }

    private function service(string $name): int
    {
        return Service::query()->where('name', $name)->value('id');
    }

    /** @param  array<string, mixed>  $item */
    private function data(array $item, array $pet = [], array $extra = []): array
    {
        return [
            'contact' => ['name' => 'Ana López', 'phone' => '55 1234 5678', 'email' => 'ana@example.com'],
            'pets' => [['name' => 'Luna', 'size' => 'chico', 'long_hair' => false, ...$pet]],
            'items' => [['pet' => 0, ...$item]],
            ...$extra,
        ];
    }

    private function hotel(string $from, string $to): array
    {
        return ['service_id' => $this->service('Hospedaje'), 'starts_on' => $from, 'ends_on' => $to, 'arrival_time' => '11:00'];
    }

    private function quote(array $data): TestResponse
    {
        return $this->postJson('/reservar/cotizar', $data);
    }

    private function online(): void
    {
        app(Settings::class)->put(['mp_access_token' => 'TEST-token']);
    }

    /** @param  array<string, mixed>  $payment */
    private function fakeMp(array $payment = []): void
    {
        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'pref', 'init_point' => 'https://mp.test/pagar']),
            '*/v1/payments/search*' => fn () => Http::response(['results' => $payment ? [$this->mpPayment($payment)] : []]),
            '*/v1/payments/777/refunds' => Http::response(['id' => 1], 201),
            '*/v1/payments/777' => fn () => Http::response($this->mpPayment($payment)),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function mpPayment(array $data): array
    {
        $payment = Payment::query()->latest('id')->first();

        return ['id' => 777, 'status' => 'approved', 'currency_id' => 'MXN', 'external_reference' => $payment->external_reference, 'transaction_amount' => $payment->amount, ...$data];
    }

    public function test_los_precios_salen_de_la_segunda_lista(): void
    {
        $slot = fn (string $name) => ['service_id' => $this->service($name), 'slots' => [['date' => '2027-03-02', 'time' => '09:00']]];

        $this->quote($this->data($slot('Baño')))->assertOk()->assertJsonPath('total', 300);
        $this->quote($this->data($slot('Baño'), ['long_hair' => true]))->assertJsonPath('total', 350);
        $this->quote($this->data($slot('Paquete completo'), ['size' => 'xxl', 'long_hair' => true]))->assertJsonPath('total', 950);
        // "Mini" no tiene precio de pelo largo en la lista: se cobra el normal.
        $this->quote($this->data($slot('Baño'), ['size' => 'mini', 'long_hair' => true]))->assertJsonPath('total', 200);
    }

    public function test_descuentos_por_estancia_y_por_banos(): void
    {
        $this->quote($this->data($this->hotel('2027-03-02', '2027-03-04')))->assertJsonPath('total', 700);
        $this->quote($this->data($this->hotel('2027-03-02', '2027-03-09')))->assertJsonPath('subtotal', 2450)->assertJsonPath('total', 2205);
        // Un mes: 350 × 30 − 20 % = 8,400, igual que en el PDF.
        $this->quote($this->data($this->hotel('2027-03-02', '2027-04-01')))->assertJsonPath('total', 8400);

        $baths = fn (array $days) => ['service_id' => $this->service('Baño'), 'slots' => array_map(fn ($d) => ['date' => $d, 'time' => '09:00'], $days)];
        $this->quote($this->data($baths(['2027-03-02', '2027-03-09'])))->assertJsonPath('total', 540);
        $this->quote($this->data($baths(['2027-03-02', '2027-03-09', '2027-03-16', '2027-03-23'])))->assertJsonPath('total', 960);
        $this->quote($this->data($baths(['2027-03-02', '2027-05-04'])))->assertUnprocessable();
    }

    public function test_paquete_de_guarderia_pide_sus_dias_exactos_en_la_semana(): void
    {
        $pack = fn (array $days) => ['service_id' => $this->service('Paquete semanal de medio día'), 'slots' => array_map(fn ($d) => ['date' => $d], $days)];

        $this->quote($this->data($pack(['2027-03-02', '2027-03-04'])))->assertUnprocessable();
        $this->quote($this->data($pack(['2027-03-02', '2027-03-04', '2027-03-15'])))->assertUnprocessable();
        $this->quote($this->data($pack(['2027-03-02', '2027-03-04', '2027-03-05'])))->assertJsonPath('total', 324);
    }

    public function test_no_acepta_fechas_pasadas_descansos_ni_horas_inventadas(): void
    {
        $bath = $this->service('Baño');

        $this->quote($this->data($this->hotel('2027-02-27', '2027-03-02')))->assertUnprocessable();
        $this->quote($this->data(['service_id' => $bath, 'slots' => [['date' => '2027-03-07', 'time' => '09:00']]]))->assertUnprocessable(); // domingo
        $this->quote($this->data(['service_id' => $bath, 'slots' => [['date' => '2027-03-02', 'time' => '09:17']]]))->assertUnprocessable();
        $this->quote($this->data(['service_id' => $bath, 'slots' => [['date' => '2027-03-02', 'time' => '18:00']]]))->assertUnprocessable(); // terminaría después del cierre
    }

    public function test_reservar_aparta_el_lugar_y_el_pago_lo_confirma(): void
    {
        $this->online();
        $this->fakeMp(['status' => 'approved']);
        $product = Product::query()->where('name', 'Carnaza grande')->first();

        $this->postJson('/reservar', $this->data($this->hotel('2027-03-02', '2027-03-04'), [], ['products' => [['id' => $product->id, 'quantity' => 2]]]))
            ->assertOk()->assertJsonPath('url', 'https://mp.test/pagar');

        $reservation = Reservation::query()->sole();
        $this->assertSame('pending', $reservation->status);
        $this->assertEquals(780, $reservation->total);
        $this->assertSame('11:00', $reservation->items()->first()->arrival_time);
        $this->assertSame(20, $product->refresh()->stock);

        $this->postJson('/webhooks/mercadopago?type=payment&data.id=777')->assertOk();

        $this->assertSame('confirmed', $reservation->refresh()->status);
        $this->assertFalse($reservation->needs_attention);
        $this->assertSame(18, $product->refresh()->stock);
        Mail::assertSent(ReservationConfirmed::class, 1);

        // Mercado Pago repite avisos: no debe descontar ni avisar dos veces.
        $this->postJson('/webhooks/mercadopago?type=payment&data.id=777')->assertOk();
        $this->assertSame(18, $product->refresh()->stock);
        Mail::assertSent(ReservationConfirmed::class, 1);
    }

    public function test_un_pago_por_menos_no_confirma(): void
    {
        $this->online();
        $this->fakeMp(['transaction_amount' => 1]);
        $this->postJson('/reservar', $this->data($this->hotel('2027-03-02', '2027-03-04')))->assertOk();
        $this->postJson('/webhooks/mercadopago?type=payment&data.id=777')->assertOk();

        $reservation = Reservation::query()->sole();
        $this->assertSame('pending', $reservation->status);
        $this->assertTrue($reservation->needs_attention);
    }

    public function test_la_firma_del_aviso_se_valida(): void
    {
        $this->online();
        app(Settings::class)->put(['mp_webhook_secret' => 'secreto']);
        $this->fakeMp(['status' => 'approved']);
        $this->postJson('/reservar', $this->data($this->hotel('2027-03-02', '2027-03-04')))->assertOk();

        $url = '/webhooks/mercadopago?type=payment&data.id=777';
        $this->postJson($url)->assertUnauthorized();
        $this->postJson($url, [], ['x-signature' => 'ts=1,v1=mala', 'x-request-id' => 'abc'])->assertUnauthorized();

        $v1 = hash_hmac('sha256', 'id:777;request-id:abc;ts:1;', 'secreto');
        $this->postJson($url, [], ['x-signature' => "ts=1,v1=$v1", 'x-request-id' => 'abc'])->assertOk();
        $this->assertSame('confirmed', Reservation::query()->sole()->status);
    }

    public function test_el_cupo_bloquea_y_se_libera_al_vencer(): void
    {
        $this->online();
        $this->fakeMp();
        app(Settings::class)->put(['hotel_capacity' => 1]);
        $data = $this->data($this->hotel('2027-03-02', '2027-03-04'));

        $this->postJson('/reservar', $data)->assertOk();
        $this->quote($data)->assertUnprocessable();
        // El día de salida queda libre para otra entrada.
        $this->quote($this->data($this->hotel('2027-03-04', '2027-03-05')))->assertOk();

        $calendar = $this->getJson('/reservar/disponibilidad?category=hotel&from=2027-03-01&to=2027-03-05')->assertOk();
        $calendar->assertExactJson([
            '2027-03-01' => ['status' => 'free'], '2027-03-02' => ['status' => 'full'], '2027-03-03' => ['status' => 'full'],
            '2027-03-04' => ['status' => 'free'], '2027-03-05' => ['status' => 'free'],
        ]);

        $this->travel(31)->minutes();
        $this->quote($data)->assertOk();
        $this->get('/reservacion/'.Reservation::query()->sole()->token)->assertOk();
        $this->assertSame('expired', Reservation::query()->sole()->status);
    }

    public function test_pago_tardio_se_respeta_y_avisa_si_ya_no_hay_lugar(): void
    {
        $this->online();
        $this->fakeMp(['status' => 'approved']);
        app(Settings::class)->put(['hotel_capacity' => 1]);
        $data = $this->data($this->hotel('2027-03-02', '2027-03-04'));

        $this->postJson('/reservar', $data)->assertOk();
        $late = Reservation::query()->sole();
        $payment = $late->payments()->sole();

        $this->travel(31)->minutes();
        $this->actingAs(User::query()->first())->post('/admin/reservations', $this->data($this->hotel('2027-03-02', '2027-03-04'), ['name' => 'Max']));
        $this->assertSame(2, Reservation::query()->count());

        app(PaymentService::class)->applyPayment([
            'id' => 777, 'status' => 'approved', 'transaction_amount' => $payment->amount, 'external_reference' => $payment->external_reference,
        ]);

        $this->assertSame('confirmed', $late->refresh()->status);
        $this->assertTrue($late->needs_attention);
    }

    public function test_las_horas_de_estetica_tomadas_salen_bloqueadas_sin_decir_de_quien(): void
    {
        $this->online();
        $this->fakeMp();
        $this->postJson('/reservar', $this->data(['service_id' => $this->service('Baño'), 'slots' => [['date' => '2027-03-02', 'time' => '10:00']]]))->assertOk();

        $response = $this->getJson('/reservar/disponibilidad?category=grooming&from=2027-03-02&to=2027-03-02')->assertOk();
        $hours = $response->json('2027-03-02.hours');
        $this->assertFalse($hours['10:00']);
        $this->assertTrue($hours['11:00']);
        $this->assertStringNotContainsString('Luna', $response->getContent());
        $this->assertStringNotContainsString('Ana', $response->getContent());
    }

    public function test_cupones(): void
    {
        $data = fn () => $this->data($this->hotel('2027-03-02', '2027-03-04'), [], ['coupon' => 'bienvenido']);

        $this->quote($data())->assertUnprocessable()->assertJsonValidationErrors('coupon'); // se siembra apagado
        Coupon::query()->update(['is_active' => true]);
        $this->quote($data())->assertJsonPath('coupon_discount', 70)->assertJsonPath('total', 630);

        $this->online();
        $this->fakeMp();
        $this->postJson('/reservar', $data())->assertOk();
        $this->postJson('/reservar', $data())->assertUnprocessable()->assertJsonValidationErrors('coupon'); // uno por cliente

        Coupon::query()->update(['value' => 100, 'max_uses_per_customer' => null]);
        $this->postJson('/reservar', $data())->assertOk();
        $this->assertSame('confirmed', Reservation::query()->latest('id')->first()->status); // total 0: no hay qué pagar
    }

    public function test_sin_mercado_pago_configurado_no_se_aparta_nada(): void
    {
        $this->postJson('/reservar', $this->data($this->hotel('2027-03-02', '2027-03-04')))->assertUnprocessable();
        $this->assertSame(0, Reservation::query()->count());
    }

    public function test_paginas_publicas(): void
    {
        foreach (['/', '/servicios', '/productos', '/ofertas', '/acerca', '/reservar'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
