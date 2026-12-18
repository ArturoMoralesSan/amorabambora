<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\Service;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        Http::preventStrayRequests();
        $this->admin = User::query()->first();
    }

    private function product(string $name = 'Carnaza grande'): Product
    {
        return Product::query()->where('name', $name)->sole();
    }

    /** @param  array<string, mixed>  $extra */
    private function reserve(array $extra = []): Reservation
    {
        $this->actingAs($this->admin)->post('/admin/reservations', [
            'contact' => ['name' => 'Ana', 'phone' => '5512345678'],
            'pets' => [['name' => 'Luna', 'size' => 'chico']],
            'items' => [['pet' => 0, 'service_id' => Service::query()->where('name', 'Hospedaje')->value('id'), 'starts_on' => '2027-03-02', 'ends_on' => '2027-03-04']],
            ...$extra,
        ])->assertSessionHasNoErrors();

        return Reservation::query()->latest('id')->first();
    }

    /** Terminal simulada: el estado de la orden se controla con $state. */
    private function point(string &$state): void
    {
        app(Settings::class)->put(['mp_access_token' => 'TEST', 'point_terminal_id' => 'TERM1']);
        $order = function () use (&$state) {
            $payment = Payment::query()->where('method', 'point')->latest('id')->first();

            return Http::response([
                'id' => 'ORD1', 'status' => $state, 'external_reference' => $payment->external_reference,
                'transactions' => ['payments' => [['id' => 'PAY1', 'amount' => (string) $payment->amount]]],
            ]);
        };
        Http::fake([
            '*/v1/orders/ORD1/cancel' => function () use (&$state, $order) {
                $state = 'canceled';

                return $order();
            },
            '*/v1/orders/ORD1/refund' => Http::response(['status' => 'refunded'], 201),
            '*/v1/orders*' => $order,
        ]);
    }

    public function test_todas_las_pantallas_abren(): void
    {
        $this->actingAs($this->admin);
        $reservation = $this->reserve();
        $state = 'processed';
        $this->point($state);
        $this->postJson('/admin/pos', ['items' => [['id' => $this->product()->id, 'quantity' => 1]]])->assertOk();

        foreach ([
            'dashboard', 'reservations', 'reservations/agenda', 'reservations/create', "reservations/{$reservation->id}", 'reservations/customers?q=ana',
            'customers', 'customers/create', "customers/{$reservation->customer_id}", "customers/{$reservation->customer_id}/edit",
            'pos', 'sales', 'sales/1', 'sales/1/ticket', 'payments', 'inventory',
            'services', 'services/create', 'services/1/edit', 'products', 'products/create', 'products/1/edit',
            'offers', 'offers/create', 'offers/1/edit', 'coupons', 'coupons/create', 'coupons/1/edit',
            'banners', 'banners/create', 'banners/1/edit', 'about', 'configuration',
            'users', 'users/create', 'users/1/edit', 'roles', 'roles/create', 'roles/2/edit', 'permissions', 'permissions/create',
        ] as $path) {
            $this->get("/admin/$path")->assertOk();
        }

        foreach (['/settings/profile', '/settings/appearance'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_permisos(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');

        $user = User::factory()->create();
        $user->assignRole('recepcion');
        $this->actingAs($user);

        $this->get('/admin/reservations')->assertOk();
        $this->get('/admin/pos')->assertOk();

        foreach (['payments', 'configuration', 'users', 'roles', 'banners', 'services/create'] as $path) {
            $this->get("/admin/$path")->assertForbidden();
        }

        // Un administrador no puede darse ni quitarle el acceso total a nadie.
        $manager = User::factory()->create();
        $manager->assignRole('administrador');
        $this->actingAs($manager);
        $this->get("/admin/users/{$this->admin->id}/edit")->assertForbidden();
        $this->post('/admin/users', [
            'name' => 'X', 'username' => 'x1', 'email' => 'x@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'role' => 'SuperAdmin',
        ])->assertSessionHasErrors('role');
    }

    public function test_el_menu_muestra_solo_lo_permitido(): void
    {
        $links = function (string $username): array {
            $menus = $this->actingAs(User::query()->where('username', $username)->sole())
                ->get('/admin/dashboard')->assertOk()->viewData('page')['props']['menus'];

            return collect($menus)->flatMap(fn ($m) => $m['is_submenu'] ? array_column($m['links'], 'name') : [$m['name']])->all();
        };

        $this->assertSame(['Panel', 'Agenda', 'Reservaciones'], $links('estilista'));
        $this->assertContains('Punto de venta', $links('recepcion'));
        $this->assertNotContains('Pagos', $links('recepcion'));
        $this->assertNotContains('Usuarios', $links('recepcion'));
        $this->assertContains('Configuración', $links('gerente'));
        $this->assertNotContains('Roles', $links('gerente'));
        $this->assertCount(19, $links('admin'));
    }

    public function test_venta_con_point_descuenta_y_regresa_existencia(): void
    {
        $product = $this->product();
        $sell = ['items' => [['id' => $product->id, 'quantity' => 3]]];

        // Sin terminal conectada no se vende ni se descuenta nada.
        $this->actingAs($this->admin)->postJson('/admin/pos', $sell)->assertUnprocessable();
        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(20, $product->refresh()->stock);

        $state = 'processed';
        $this->point($state);
        $this->postJson('/admin/pos', $sell)->assertOk()->assertJsonPath('payment.status', 'approved')->assertJsonPath('payment.method', 'point');
        $this->assertSame(17, $product->refresh()->stock);
        $this->postJson('/admin/pos', ['items' => [['id' => $product->id, 'quantity' => 18]]])->assertUnprocessable();

        $this->post('/admin/payments/'.Payment::query()->sole()->id.'/refund')->assertSessionHasNoErrors();
        $this->assertSame('cancelled', Sale::query()->sole()->status);
        $this->assertSame(20, $product->refresh()->stock);
    }

    public function test_venta_en_cero_por_cupon_no_usa_la_terminal(): void
    {
        Coupon::query()->update(['is_active' => true, 'type' => 'percent', 'value' => 100]);

        $this->actingAs($this->admin)->postJson('/admin/pos', ['items' => [['id' => $this->product()->id, 'quantity' => 1]], 'coupon' => 'BIENVENIDO'])
            ->assertOk()->assertJsonPath('payment.method', 'free')->assertJsonPath('payment.status', 'approved');
    }

    public function test_oferta_en_producto_aplica_en_caja(): void
    {
        $this->actingAs($this->admin);
        $product = $this->product();
        $this->post('/admin/offers', [
            'name' => 'Premios 2+', 'type' => 'percent', 'value' => 50, 'scope' => 'category', 'category' => 'Premios', 'min_quantity' => 2, 'is_active' => true, 'show_on_site' => false,
        ])->assertSessionHasNoErrors();

        $this->postJson('/admin/pos/quote', ['items' => [['id' => $product->id, 'quantity' => 1]]])->assertJsonPath('total', 40);
        $this->postJson('/admin/pos/quote', ['items' => [['id' => $product->id, 'quantity' => 2]]])->assertJsonPath('total', 40)->assertJsonPath('discount', 40);

        $this->post('/admin/offers', ['name' => 'Mala', 'type' => 'percent', 'value' => 150, 'scope' => 'all', 'min_quantity' => 1])->assertSessionHasErrors('value');
        $this->assertSame(6, Offer::query()->count());
    }

    public function test_point_aprobado_y_cancelado(): void
    {
        $this->actingAs($this->admin);
        $state = 'created';
        $this->point($state);
        $product = $this->product();
        $sell = ['items' => [['id' => $product->id, 'quantity' => 2]]];

        $id = $this->postJson('/admin/pos', $sell)->assertOk()->assertJsonPath('payment.status', 'pending')->json('payment.id');
        $this->assertSame(18, $product->refresh()->stock);

        $this->postJson("/admin/payments/$id/sync")->assertJsonPath('status', 'pending');
        $state = 'processed';
        $this->postJson("/admin/payments/$id/sync")->assertJsonPath('status', 'approved');
        $this->assertSame('completed', Sale::query()->latest('id')->first()->status);

        $state = 'created';
        $id = $this->postJson('/admin/pos', $sell)->assertOk()->json('payment.id');
        $this->postJson("/admin/payments/$id/cancel")->assertJsonPath('status', 'cancelled');
        $this->assertSame('cancelled', Sale::query()->latest('id')->first()->status);
        $this->assertSame(18, $product->refresh()->stock);
    }

    public function test_cobrar_y_cancelar_reservacion_en_mostrador(): void
    {
        $this->actingAs($this->admin);
        $state = 'processed';
        $this->point($state);
        $reservation = $this->reserve();
        $this->assertSame('pending', $reservation->status);
        $this->assertNull($reservation->expires_at);

        $this->post("/admin/reservations/{$reservation->id}/advance")->assertSessionHasErrors();
        $this->post("/admin/reservations/{$reservation->id}/collect")->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $reservation->refresh()->status);
        $this->post("/admin/reservations/{$reservation->id}/collect")->assertSessionHasErrors(); // no se cobra dos veces

        $this->post("/admin/reservations/{$reservation->id}/cancel", ['reason' => 'Viaje cancelado'])->assertSessionHasNoErrors();
        $this->post('/admin/payments/'.$reservation->payments()->sole()->id.'/refund')->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $reservation->refresh()->status);
        $this->assertNotEmpty($this->admin->notifications);
    }

    public function test_point_en_reservacion(): void
    {
        $this->actingAs($this->admin);
        $state = 'created';
        $this->point($state);
        $reservation = $this->reserve();

        $this->post("/admin/reservations/{$reservation->id}/collect")->assertSessionHasNoErrors();
        $this->post("/admin/reservations/{$reservation->id}/cancel")->assertSessionHasErrors();

        $state = 'processed';
        $this->postJson('/webhooks/mercadopago?type=order&data.id=ORD1')->assertOk();
        $this->assertSame('confirmed', $reservation->refresh()->status);

        $this->post('/admin/payments/'.$reservation->payments()->sole()->id.'/refund')->assertSessionHasNoErrors();
        $this->assertTrue($reservation->refresh()->needs_attention); // sigue vigente y ya sin pago
    }

    public function test_crear_y_cobrar_con_point(): void
    {
        // Sin terminal: la reservación se guarda y queda por cobrar.
        $first = $this->reserve(['charge' => true]);
        $this->assertSame('pending', $first->status);
        $this->assertSame(0, $first->payments()->count());

        $state = 'processed';
        $this->point($state);
        $this->assertSame(0, $this->reserve()->payments()->count()); // solo se cobra si se pide
        $paid = $this->reserve(['charge' => true]);
        $this->assertSame('confirmed', $paid->status);
        $this->assertSame('point', $paid->payments()->sole()->method);

        // Rechazado en la terminal: sigue pendiente y se puede reintentar.
        $state = 'failed';
        $rejected = $this->reserve(['charge' => true]);
        $this->assertSame('pending', $rejected->status);
        $this->assertSame('cancelled', $rejected->payments()->sole()->status);
    }

    public function test_pago_combinado_de_reservacion(): void
    {
        $reservation = $this->reserve();
        $url = "/admin/reservations/{$reservation->id}/collect";
        $total = $reservation->total;

        // No cuadra con el total, o falta la terminal: no se registra nada.
        $this->post($url, ['parts' => ['cash' => 100]])->assertSessionHasErrors('payment');
        $this->post($url, ['parts' => ['cash' => 100, 'card' => $total - 100]])->assertSessionHasErrors('payment');
        $this->assertSame(0, $reservation->payments()->count());

        // La tarjeta no pasa: el efectivo tampoco queda como cobrado.
        $state = 'failed';
        $this->point($state);
        $parts = ['cash' => 100, 'transfer' => 150.5, 'card' => $total - 250.5];
        $this->post($url, ['parts' => $parts])->assertSessionHasErrors('payment');
        $this->assertSame(3, $reservation->payments()->where('status', 'cancelled')->count());
        $this->assertSame('pending', $reservation->refresh()->status);

        // Mientras la terminal espera, lo demás también.
        $state = 'created';
        $this->post($url, ['parts' => $parts])->assertSessionHasNoErrors();
        $this->assertEquals(0, $reservation->paid());

        $state = 'processed';
        $point = $reservation->payments()->where('method', 'point')->latest('id')->first();
        $this->postJson("/admin/payments/{$point->id}/sync")->assertJsonPath('status', 'approved');
        $this->assertSame('confirmed', $reservation->refresh()->status);
        $this->assertEquals($total, $reservation->paid());
        $this->assertFalse($reservation->needs_attention);
        $this->post($url, ['parts' => ['cash' => $total]])->assertSessionHasErrors('payment'); // no se cobra dos veces
    }

    public function test_venta_en_efectivo_y_transferencia_sin_terminal(): void
    {
        $product = $this->product(); // $40
        $this->actingAs($this->admin)->postJson('/admin/pos', ['items' => [['id' => $product->id, 'quantity' => 3]], 'parts' => ['cash' => 70, 'transfer' => 50]])
            ->assertOk()->assertJsonPath('payment.status', 'approved');

        $sale = Sale::query()->sole();
        $this->assertSame('completed', $sale->status);
        $this->assertEquals(['cash' => 70, 'transfer' => 50], $sale->payments()->pluck('amount', 'method')->all());
        $this->get("/admin/sales/{$sale->id}/ticket")->assertSee('Efectivo')->assertSee('Transferencia');

        // Devolver una venta devuelve todos sus pagos.
        $this->post('/admin/payments/'.$sale->payments()->first()->id.'/refund')->assertSessionHasNoErrors();
        $this->assertSame(2, $sale->payments()->where('status', 'refunded')->count());
        $this->assertSame('cancelled', $sale->refresh()->status);
        $this->assertSame(20, $product->refresh()->stock);
    }

    public function test_el_inicio_cobra_reservaciones_con_point(): void
    {
        $this->actingAs($this->admin);
        $state = 'created';
        $this->point($state);
        $reservation = $this->reserve();

        $this->get('/admin/dashboard')->assertInertia(fn ($page) => $page->where('unpaid.0.id', $reservation->id)->where('unpaid.0.waiting', null));
        $this->from('/admin/dashboard')->post("/admin/reservations/{$reservation->id}/collect")->assertRedirect('/admin/dashboard');
        $payment = $reservation->payments()->sole();
        $this->assertSame('point', $payment->method);
        $this->get('/admin/dashboard')->assertInertia(fn ($page) => $page->where('unpaid.0.waiting', $payment->id));

        $state = 'processed';
        $this->postJson("/admin/payments/{$payment->id}/sync")->assertOk()->assertJsonPath('status', 'approved');
        $this->get('/admin/dashboard')->assertInertia(fn ($page) => $page->has('unpaid', 0));
    }

    public function test_las_imagenes_se_guardan_en_public_uploads(): void
    {
        $this->actingAs($this->admin);
        $data = ['title' => 'Promo', 'sort_order' => 2, 'is_active' => true];
        $this->post('/admin/banners', [...$data, 'image' => UploadedFile::fake()->image('foto.jpg', 50, 50)])->assertSessionHasNoErrors();

        $banner = Banner::query()->where('title', 'Promo')->sole();
        $first = $banner->image;
        $this->assertMatchesRegularExpression('#^uploads/banners/\w+\.(jpg|jpeg)$#', $first);
        $this->assertFileExists(public_path($first));

        $this->put("/admin/banners/{$banner->id}", [...$data, 'image' => UploadedFile::fake()->image('otra.png', 50, 50)])->assertSessionHasNoErrors();
        $this->assertFileDoesNotExist(public_path($first));
        $second = $banner->refresh()->image;

        $this->put("/admin/banners/{$banner->id}", $data);
        $this->assertSame($second, $banner->refresh()->image); // editar sin subir otra la conserva

        $this->post('/admin/banners', [...$data, 'image' => UploadedFile::fake()->create('malo.php', 5, 'application/x-php')])->assertSessionHasErrors('image');

        $this->delete("/admin/banners/{$banner->id}");
        $this->assertFileDoesNotExist(public_path($second));
    }

    public function test_galeria_de_productos_y_servicios(): void
    {
        $this->actingAs($this->admin);
        $photo = fn (string $name) => UploadedFile::fake()->image($name, 50, 50);
        $product = $this->product();
        $service = Service::query()->where('name', 'Baño')->sole();
        $base = ['name' => 'Carnaza grande', 'category' => 'Premios', 'price' => 40, 'min_stock' => 5, 'track_stock' => true, 'is_active' => true];

        // Sin fotos el sitio recibe la lista vacía y muestra su icono.
        $this->assertSame([], $product->photos());

        $this->put("/admin/products/{$product->id}", [...$base, 'gallery' => [$photo('a.jpg'), $photo('b.png')]])->assertSessionHasNoErrors();
        [$first, $second] = $product->gallery()->get()->all();
        $this->assertStringStartsWith('uploads/products/', $first->image);
        $this->assertFileExists(public_path($first->image));
        $this->assertSame([$first->image, $second->image], $product->refresh()->photos());
        $this->get("/admin/products/{$product->id}/edit")->assertInertia(fn ($page) => $page->has('record.gallery', 2));

        // Quitar una y agregar otra; guardar sin tocar la galería la conserva.
        $this->put("/admin/products/{$product->id}", [...$base, 'gallery' => [$photo('c.jpg')], 'gallery_remove' => [$first->id]])->assertSessionHasNoErrors();
        $this->assertFileDoesNotExist(public_path($first->image));
        $this->put("/admin/products/{$product->id}", $base)->assertSessionHasNoErrors();
        $this->assertSame(2, $product->gallery()->count());

        // La galería de otro registro no se toca, aunque se mande su id.
        $prices = ['name' => 'Baño', 'category' => 'grooming', 'sessions' => 1, 'sort_order' => 1, 'is_active' => true, 'prices' => ['mini' => 200]];
        $this->put("/admin/services/{$service->id}", [...$prices, 'gallery' => [$photo('s.jpg')], 'gallery_remove' => [$second->id]])->assertSessionHasNoErrors();
        $this->assertModelExists($second);
        $bath = $service->gallery()->sole()->image;
        $this->get('/')->assertInertia(fn ($page) => $page->where('areas.1.category', 'grooming')->where('areas.1.photo', $bath)->where('areas.0.photo', null));
        $this->get('/servicios')->assertInertia(fn ($page) => $page->where('services.grooming', fn ($list) => collect($list)->firstWhere('name', 'Baño')['photos'] === [$bath]));

        $this->put("/admin/products/{$product->id}", [...$base, 'gallery' => array_fill(0, 11, $photo('x.jpg'))])->assertSessionHasErrors('gallery');
        $this->put("/admin/products/{$product->id}", [...$base, 'gallery' => [UploadedFile::fake()->create('malo.php', 5, 'application/x-php')]])->assertSessionHasErrors('gallery.0');

        // Al eliminar el registro se van también sus archivos.
        $files = $product->gallery()->pluck('image');
        $this->delete("/admin/products/{$product->id}");
        $this->delete("/admin/services/{$service->id}");
        $files->push($bath)->each(fn ($file) => $this->assertFileDoesNotExist(public_path($file)));
        $this->assertDatabaseCount('gallery_images', 0);
    }

    public function test_cada_pagina_muestra_sus_heros(): void
    {
        $this->actingAs($this->admin);

        foreach (['services' => 'servicios', 'products' => 'productos', 'offers' => 'ofertas', 'about' => 'acerca', 'booking' => 'reservar'] as $page => $path) {
            $this->get("/$path")->assertInertia(fn ($p) => $p->has('banners', 0));
            $this->post('/admin/banners', ['page' => $page, 'title' => "Hero $page", 'sort_order' => 1, 'is_active' => true])->assertSessionHasNoErrors();
            $this->get("/$path")->assertInertia(fn ($p) => $p->has('banners', 1)->where('banners.0.title', "Hero $page"));
        }

        $this->get('/')->assertInertia(fn ($p) => $p->has('banners', 1)); // el inicio conserva solo el suyo
        $this->post('/admin/banners', ['page' => 'otra', 'title' => 'X', 'sort_order' => 1])->assertSessionHasErrors('page');
    }

    public function test_configuracion_cifra_y_no_muestra_credenciales(): void
    {
        $this->actingAs($this->admin);
        $values = array_diff_key(Settings::DEFAULTS, array_flip(Settings::SECRETS));

        $this->put('/admin/configuration', [...$values, 'mp_access_token' => 'APP_USR-secreto', 'hotel_capacity' => 7])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('settings', ['value' => 'APP_USR-secreto']);
        $this->assertSame('APP_USR-secreto', app(Settings::class)->get('mp_access_token'));
        $this->assertStringNotContainsString('APP_USR-secreto', $this->get('/admin/configuration')->getContent());

        $this->put('/admin/configuration', $values)->assertSessionHasNoErrors(); // vacío = conservar
        $this->assertSame('APP_USR-secreto', app(Settings::class)->get('mp_access_token'));
        $this->put('/admin/configuration', [...$values, 'clear' => ['mp_access_token']]);
        $this->assertSame('', app(Settings::class)->get('mp_access_token'));
    }

    public function test_editar_precios_de_un_servicio(): void
    {
        $service = Service::query()->where('name', 'Hospedaje')->sole();
        $this->actingAs($this->admin)->put("/admin/services/{$service->id}", [
            'name' => 'Hospedaje', 'category' => 'hotel', 'sessions' => 1, 'sort_order' => 1, 'is_active' => true, 'prices' => ['mini' => 310, 'mini_long' => 330, 'chico' => ''],
        ])->assertSessionHasNoErrors();

        $service->load('prices');
        $this->assertSame(310.0, $service->priceFor('mini', false));
        $this->assertSame(330.0, $service->priceFor('mini', true));
        $this->assertNull($service->priceFor('chico', false));
    }
}
