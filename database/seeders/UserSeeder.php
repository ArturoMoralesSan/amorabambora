<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Un usuario por rol. Cambia las contraseñas en el panel antes de publicar el sitio. */
class UserSeeder extends Seeder
{
    public const PASSWORD = 'Amora2026';

    private const USERS = [
        ['admin', 'Super Administrador', 'SuperAdmin', 'ramon.morales41@gmail.com'],
        ['gerente', 'Gerente', 'administrador', 'gerente@amorabambora.test'],
        ['recepcion', 'Recepción', 'recepcion', 'recepcion@amorabambora.test'],
        ['estilista', 'Estilista', 'estilista', 'estilista@amorabambora.test'],
    ];

    public function run(): void
    {
        foreach (self::USERS as [$username, $name, $role, $email]) {
            User::query()->firstOrCreate(
                ['username' => $username],
                [
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make(self::PASSWORD),
                    'is_active' => true,
                ],
            )->syncRoles([$role]);
        }
    }
}
