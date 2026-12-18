<?php

use App\Http\Controllers\Admin\AboutController;
use App\Http\Controllers\Admin\AgendaController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\PosController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReservationController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SaleController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Sitio
|--------------------------------------------------------------------------
*/

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('servicios', [SiteController::class, 'services'])->name('services');
Route::get('productos', [SiteController::class, 'shop'])->name('shop');
Route::get('ofertas', [SiteController::class, 'offersPage'])->name('offers');
Route::get('acerca', [SiteController::class, 'about'])->name('about');

Route::get('reservar', [BookingController::class, 'create'])->name('booking');
Route::post('reservar', [BookingController::class, 'store'])->middleware('throttle:6,1')->name('booking.store');

Route::middleware('throttle:90,1')->group(function () {
    Route::get('reservar/disponibilidad', [BookingController::class, 'availability'])->name('booking.availability');
    Route::post('reservar/cotizar', [BookingController::class, 'quote'])->name('booking.quote');
    Route::get('reservacion/{token}', [BookingController::class, 'show'])->name('reservations.public');
    Route::get('reservacion/{token}/estado', [BookingController::class, 'status'])->name('reservations.status');
    Route::post('reservacion/{token}/pagar', [BookingController::class, 'pay'])->name('reservations.pay');
});

Route::post('webhooks/mercadopago', MercadoPagoWebhookController::class)->name('webhooks.mercadopago');

/*
|--------------------------------------------------------------------------
| Panel
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {

    Route::get('dashboard', DashboardController::class)->name('dashboard')->middleware('permission:dashboard.view');

    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');

    /* Reservaciones */
    Route::controller(ReservationController::class)->prefix('reservations')->name('reservations.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:reservations.view');
        Route::get('agenda', AgendaController::class)->name('agenda')->middleware('permission:reservations.view');
        Route::get('create', 'create')->name('create')->middleware('permission:reservations.create');
        Route::get('customers', 'customers')->name('customers')->middleware('permission:reservations.create');
        Route::post('/', 'store')->name('store')->middleware('permission:reservations.create');
        Route::get('{reservation}', 'show')->name('show')->middleware('permission:reservations.view');
        Route::post('{reservation}/advance', 'advance')->name('advance')->middleware('permission:reservations.edit');
        Route::put('{reservation}/notes', 'notes')->name('notes')->middleware('permission:reservations.edit');
        Route::post('{reservation}/collect', 'collect')->name('collect')->middleware('permission:pos.sell');
        Route::post('{reservation}/cancel', 'cancel')->name('cancel')->middleware('permission:reservations.cancel');
    });

    /* Punto de venta */
    Route::controller(PosController::class)->middleware('permission:pos.sell')->group(function () {
        Route::get('pos', 'index')->name('pos.index');
        Route::post('pos/quote', 'quote')->name('pos.quote');
        Route::post('pos', 'store')->name('pos.store');
    });

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index')->middleware('permission:sales.view');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show')->middleware('permission:sales.view');
    Route::get('sales/{sale}/ticket', [SaleController::class, 'ticket'])->name('sales.ticket')->middleware('permission:sales.view|pos.sell');

    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index')->middleware('permission:payments.view');
    Route::post('payments/{payment}/sync', [PaymentController::class, 'sync'])->name('payments.sync')->middleware('permission:pos.sell');
    Route::post('payments/{payment}/cancel', [PaymentController::class, 'cancelPoint'])->name('payments.cancel')->middleware('permission:pos.sell');
    Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])->name('payments.refund')->middleware('permission:payments.refund');

    /* Inventario */
    Route::get('inventory', [ProductController::class, 'inventory'])->name('inventory.index')->middleware('permission:inventory.view');
    Route::post('inventory', [ProductController::class, 'move'])->name('inventory.store')->middleware('permission:inventory.edit');

    /* Catálogos, sitio y seguridad */
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show')->middleware('permission:customers.view');
    Route::post('customers/{customer}/pets', [CustomerController::class, 'savePet'])->name('customers.pets')->middleware('permission:customers.edit');

    foreach ([
        'customers' => CustomerController::class,
        'services' => ServiceController::class,
        'products' => ProductController::class,
        'offers' => OfferController::class,
        'coupons' => CouponController::class,
        'banners' => BannerController::class,
        'users' => UserController::class,
        'roles' => RoleController::class,
        'permissions' => PermissionController::class,
    ] as $module => $controller) {
        Route::resource($module, $controller)->except('show')
            ->middlewareFor('index', "permission:$module.view")
            ->middlewareFor(['create', 'store'], "permission:$module.create")
            ->middlewareFor(['edit', 'update'], "permission:$module.edit")
            ->middlewareFor('destroy', "permission:$module.delete");
    }

    Route::middleware('permission:about.edit')->group(function () {
        Route::get('about', [AboutController::class, 'edit'])->name('about.edit');
        Route::post('about', [AboutController::class, 'update'])->name('about.update');
        Route::delete('about/images/{image}', [AboutController::class, 'destroyImage'])->name('about.images.destroy');
    });

    Route::middleware('permission:settings.edit')->group(function () {
        Route::get('configuration', [SettingController::class, 'edit'])->name('configuration.edit');
        Route::put('configuration', [SettingController::class, 'update'])->name('configuration.update');
        Route::post('configuration/terminals', [SettingController::class, 'terminals'])->name('configuration.terminals');
        Route::post('configuration/terminal', [SettingController::class, 'enableTerminal'])->name('configuration.terminal');
    });
});

require __DIR__.'/settings.php';
