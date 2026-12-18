<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Configuración editable desde el panel. Las credenciales se guardan cifradas.
 */
class Settings
{
    public const DEFAULTS = [
        // Negocio
        'business_name' => 'AmoraBambora',
        'tagline' => 'Hotel, estética y guardería para mascotas',
        'phone' => '',
        'whatsapp' => '',
        'email' => '',
        'address' => '',
        'maps_url' => '',
        'hours' => '',
        'facebook' => '',
        'instagram' => '',
        'tiktok' => '',
        // Reservaciones
        'hotel_capacity' => '10',
        'daycare_capacity' => '15',
        'grooming_capacity' => '1',
        'grooming_start' => '09:00',
        'grooming_end' => '18:00',
        'grooming_interval' => '60',
        'checkin_time' => '09:00',
        'checkout_time' => '18:00',
        'closed_weekdays' => '0',
        'blocked_dates' => '',
        'hold_minutes' => '30',
        'max_days_ahead' => '180',
        // Mercado Pago
        'mp_access_token' => '',
        'mp_webhook_secret' => '',
        'point_access_token' => '',
        'point_webhook_secret' => '',
        'point_terminal_id' => '',
    ];

    public const SECRETS = ['mp_access_token', 'mp_webhook_secret', 'point_access_token', 'point_webhook_secret'];

    public const PUBLIC = ['business_name', 'tagline', 'phone', 'whatsapp', 'email', 'address', 'maps_url', 'hours', 'facebook', 'instagram', 'tiktok'];

    /** @var array<string, ?string>|null */
    private ?array $values = null;

    public function get(string $key): string
    {
        $this->values ??= Setting::query()->pluck('value', 'key')->all();
        $value = $this->values[$key] ?? null;

        if ($value === null) {
            return self::DEFAULTS[$key] ?? '';
        }

        if (in_array($key, self::SECRETS, true) && $value !== '') {
            try {
                return Crypt::decryptString($value);
            } catch (DecryptException) {
                return ''; // cambió APP_KEY: hay que capturarla de nuevo
            }
        }

        return $value;
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    /** @return array<int, string> */
    public function list(string $key): array
    {
        return array_values(array_filter(preg_split('/[\s,]+/', $this->get($key)) ?: [], fn ($v) => $v !== ''));
    }

    /** @param  array<string, mixed>  $values */
    public function put(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            $value = trim((string) $value);

            if ($value !== '' && in_array($key, self::SECRETS, true)) {
                $value = Crypt::encryptString($value);
            }

            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->values = null;
    }

    /** @return array<string, string> */
    public function public(): array
    {
        return collect(self::PUBLIC)->mapWithKeys(fn ($k) => [$k => $this->get($k)])->all();
    }
}
