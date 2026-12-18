<?php

namespace Database\Seeders;

use App\Models\Link;
use App\Models\Menu;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        Link::query()->delete();
        Menu::query()->delete();

        Menu::create([
            'name' => 'Panel', 'icon' => 'LayoutDashboard', 'order' => 1, 'route' => 'admin.dashboard', 'is_submenu' => false,
            'permission_id' => Permission::query()->where('name', 'dashboard.view')->value('id'),
        ]);

        $this->menu('Reservaciones', 'CalendarDays', 2, [
            ['Agenda', 'CalendarDays', 'admin.reservations.agenda', 'reservations.view'],
            ['Reservaciones', 'ClipboardList', 'admin.reservations.index', 'reservations.view'],
            ['Nueva reservación', 'CalendarPlus', 'admin.reservations.create', 'reservations.create'],
            ['Clientes y mascotas', 'PawPrint', 'admin.customers.index', 'customers.view'],
        ]);

        $this->menu('Ventas', 'ShoppingCart', 3, [
            ['Punto de venta', 'ScanBarcode', 'admin.pos.index', 'pos.sell'],
            ['Ventas', 'Receipt', 'admin.sales.index', 'sales.view'],
            ['Pagos', 'CreditCard', 'admin.payments.index', 'payments.view'],
        ]);

        $this->menu('Catálogo', 'Package', 4, [
            ['Servicios', 'Scissors', 'admin.services.index', 'services.view'],
            ['Productos', 'Coffee', 'admin.products.index', 'products.view'],
            ['Inventario', 'Boxes', 'admin.inventory.index', 'inventory.view'],
            ['Ofertas y descuentos', 'Tag', 'admin.offers.index', 'offers.view'],
            ['Cupones', 'Ticket', 'admin.coupons.index', 'coupons.view'],
        ]);

        $this->menu('Sitio', 'Image', 5, [
            ['Banners', 'Images', 'admin.banners.index', 'banners.view'],
            ['Acerca de', 'BookOpen', 'admin.about.edit', 'about.edit'],
        ]);

        $this->menu('Administración', 'Settings', 6, [
            ['Configuración', 'Settings', 'admin.configuration.edit', 'settings.edit'],
            ['Usuarios', 'Users', 'admin.users.index', 'users.view'],
            ['Roles', 'Shield', 'admin.roles.index', 'roles.view'],
            ['Permisos', 'KeyRound', 'admin.permissions.index', 'permissions.view'],
        ]);
    }

    /** @param  array<int, array{string, string, string, string}>  $links */
    private function menu(string $name, string $icon, int $order, array $links): void
    {
        $menu = Menu::create(['name' => $name, 'icon' => $icon, 'order' => $order, 'route' => null, 'is_submenu' => true]);

        foreach ($links as $i => [$label, $linkIcon, $route, $permission]) {
            $menu->links()->create([
                'name' => $label,
                'icon' => $linkIcon,
                'order' => $i + 1,
                'route' => $route,
                'permission_id' => Permission::query()->where('name', $permission)->value('id'),
            ]);
        }
    }
}
