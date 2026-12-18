<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Heros y fotos de muestra (Unsplash, uso libre) mientras llegan las del negocio.
 * Se corre aparte: php artisan db:seed --class=DemoPhotosSeeder
 * No toca registros que ya tengan fotos y se puede repetir sin duplicar.
 */
class DemoPhotosSeeder extends Seeder
{
    private const BANNERS = [
        ['home', 'Un baño que sí va a disfrutar', 'Baño, corte, deslanado, uñas y dientes, con paciencia y mucho cariño.', 'bano', 'Agendar cita', '/reservar?area=grooming'],
        ['home', 'Días de juego y nuevos amigos', 'Guardería por medio día, media tarde o el día completo.', 'juego', 'Reservar guardería', '/reservar?area=daycare'],
        ['services', 'Todo lo que tu mascota necesita', 'Hotel, estética y guardería en un mismo lugar.', 'feliz', 'Reservar ahora', '/reservar'],
        ['products', 'Un café para ti, un premio para tu mascota', 'Disfruta de nuestra cafetería y llévate algo rico a casa.', 'cafe', null, null],
        ['offers', 'Consiéntelo y ahorra', 'Aprovecha nuestras ofertas: el descuento se aplica solo al reservar.', 'bulldog', 'Reservar ahora', '/reservar'],
        ['about', 'Aquí todos son familia', 'Un lugar hecho con cariño para quienes aman a sus mascotas.', 'amigos', null, null],
        ['booking', 'Su lugar lo está esperando', 'Elige el servicio y la fecha; nosotros ponemos el cariño.', 'paseo', null, null],
    ];

    private const SERVICES = [
        'Hospedaje' => ['descanso', 'corgi', 'cachorro'],
        'Baño' => ['bano', 'golden', 'paseo'],
        'Corte' => ['peludo'],
        'Baño + corte' => ['golden', 'bano'],
        'Paquete completo' => ['paseo', 'bano', 'peludo'],
        'Medio día' => ['juego', 'corriendo'],
        'Media tarde' => ['corriendo', 'peludo'],
        'Día completo' => ['amigos', 'juego', 'feliz'],
        'Paquete semanal de medio día' => ['feliz', 'juego'],
        'Paquete semanal de día completo' => ['paseo', 'amigos'],
    ];

    private const PRODUCTS = [
        'Capuchino chico' => ['cafe-mesa', 'cafe'],
        'Capuchino grande' => ['cafe', 'cafe-mesa'],
        'Latte chico' => ['cafe', 'cafe-mesa'],
        'Latte grande' => ['cafe-mesa', 'cafe'],
        'Expresso chico' => ['expresso'],
        'Expresso grande' => ['expresso'],
        'Galletas para mascota (demo)' => ['galletas'],
        'Croquetas adulto 2 kg (demo)' => ['croquetas'],
    ];

    public function run(): void
    {
        foreach (self::BANNERS as $i => [$page, $title, $description, $photo, $button, $url]) {
            Banner::query()->firstOrCreate(['image' => self::path($photo)], [
                'page' => $page, 'title' => $title, 'description' => $description,
                'button_text' => $button, 'button_url' => $url, 'sort_order' => $i + 2, 'is_active' => true,
            ]);
        }

        foreach ([Service::class => self::SERVICES, Product::class => self::PRODUCTS] as $model => $list) {
            foreach ($list as $name => $photos) {
                $record = $model::query()->where('name', $name)->first();

                if (! $record || $record->photos()) {
                    continue;
                }

                foreach ($photos as $order => $photo) {
                    $record->gallery()->create(['image' => self::path($photo), 'sort_order' => $order + 1]);
                }
            }
        }
    }

    private static function path(string $photo): string
    {
        return "images/demo/$photo.jpg";
    }
}
