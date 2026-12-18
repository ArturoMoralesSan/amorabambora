<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        'dashboard.view',
        'reservations.view', 'reservations.create', 'reservations.edit', 'reservations.cancel',
        'pos.sell',
        'sales.view',
        'payments.view', 'payments.refund',
        'inventory.view', 'inventory.edit',
        'customers.view', 'customers.create', 'customers.edit', 'customers.delete',
        'services.view', 'services.create', 'services.edit', 'services.delete',
        'products.view', 'products.create', 'products.edit', 'products.delete',
        'offers.view', 'offers.create', 'offers.edit', 'offers.delete',
        'coupons.view', 'coupons.create', 'coupons.edit', 'coupons.delete',
        'banners.view', 'banners.create', 'banners.edit', 'banners.delete',
        'about.edit',
        'settings.edit',
        'users.view', 'users.create', 'users.edit', 'users.delete',
        'roles.view', 'roles.create', 'roles.edit', 'roles.delete',
        'permissions.view', 'permissions.create', 'permissions.edit', 'permissions.delete',
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // SuperAdmin: acceso total mediante Gate::before.
        Role::firstOrCreate(['name' => 'SuperAdmin', 'guard_name' => 'web'])->syncPermissions([]);

        // Administrador: opera todo el negocio, sin tocar roles ni permisos.
        Role::firstOrCreate(['name' => 'administrador', 'guard_name' => 'web'])->syncPermissions(
            array_filter(self::PERMISSIONS, fn ($p) => ! str_starts_with($p, 'roles.') && ! str_starts_with($p, 'permissions.')),
        );

        // Recepción: reserva, cobra y vende.
        Role::firstOrCreate(['name' => 'recepcion', 'guard_name' => 'web'])->syncPermissions([
            'dashboard.view',
            'reservations.view', 'reservations.create', 'reservations.edit', 'reservations.cancel',
            'pos.sell', 'sales.view',
            'inventory.view',
            'customers.view', 'customers.create', 'customers.edit',
            'services.view', 'products.view', 'offers.view', 'coupons.view',
        ]);

        // Estilista: ve su agenda y marca el avance.
        Role::firstOrCreate(['name' => 'estilista', 'guard_name' => 'web'])->syncPermissions([
            'dashboard.view', 'reservations.view', 'reservations.edit',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
