<?php

namespace Database\Seeders;

use App\Models\AboutPage;
use App\Models\Banner;
use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Precios de la segunda lista del PDF "Hotel amorabambora" y contenido de muestra.
 */
class CatalogSeeder extends Seeder
{
    /** Columnas de la lista de estética. PL = pelo largo. */
    private const COLUMNS = [
        ['mini', false], ['chico', false], ['chico', true], ['mediano', false], ['mediano', true], ['grande', false],
        ['grande', true], ['xl', false], ['xl', true], ['xxl', false], ['xxl', true],
    ];

    private const GROOMING = [
        'Baño' => ['Incluye corte de uñas.', [200, 300, 350, 400, 450, 500, 550, 600, 650, 700, 750]],
        'Cepillado' => ['Cepillado para quitar nudos y pelo suelto.', [50, 50, 50, 70, 70, 100, 150, 150, 200, 200, 250]],
        'Corte' => ['Corte de pelo, sin baño.', [200, 300, 350, 400, 450, 500, 550, 600, 650, 700, 750]],
        'Baño + corte' => ['Baño y corte de pelo.', [350, 450, 450, 550, 550, 650, 650, 750, 750, 850, 850]],
        'Baño + deslanado' => ['Baño y retiro de pelo muerto.', [250, 350, 400, 450, 500, 550, 600, 650, 700, 750, 800]],
        'Baño + corte + uñas + dientes' => ['Baño, corte de pelo, uñas y limpieza de dientes.', [380, 480, 480, 580, 580, 680, 680, 780, 780, 880, 880]],
        'Baño + corte + uñas + dientes + deslanado' => ['Todo lo anterior más deslanado.', [400, 500, 500, 600, 600, 700, 700, 800, 800, 900, 900]],
        'Paquete completo' => ['Baño, corte, uñas, dientes, deslanado y manicure.', [420, 520, 520, 630, 630, 730, 730, 840, 840, 950, 950]],
        'Manicure' => ['Limado y cuidado de uñas.', [20, 20, 20, 30, 30, 30, 30, 40, 40, 50, 50]],
    ];

    private const HOTEL = ['mini' => 300, 'chico' => 350, 'mediano' => 400, 'grande' => 450, 'xl' => 500, 'xxl' => 550];

    public function run(): void
    {
        if (Service::query()->exists()) {
            return; // No encimar precios que ya se editaron desde el panel.
        }

        $hotel = Service::query()->create([
            'category' => 'hotel', 'name' => 'Hospedaje', 'sort_order' => 1, 'image' => 'images/hotel.png',
            'description' => 'Precio por noche según el tamaño de tu mascota.',
        ]);
        $this->prices($hotel, self::HOTEL);

        $order = 1;

        foreach (self::GROOMING as $name => [$description, $prices]) {
            $service = Service::query()->create(['category' => 'grooming', 'name' => $name, 'description' => $description, 'sort_order' => $order++]);

            foreach (self::COLUMNS as $i => [$size, $long]) {
                $service->prices()->create(['size' => $size, 'long_hair' => $long, 'price' => $prices[$i]]);
            }
        }

        foreach ([
            ['Medio día', 'De 9 am a 1 pm.', 120, 1],
            ['Media tarde', 'De 3 pm a 6 pm.', 120, 1],
            ['Día completo', 'De 9 am a 6 pm.', 200, 1],
            ['Paquete semanal de medio día', 'Tres visitas de medio día en la misma semana.', 324, 3],
            ['Paquete semanal de día completo', 'Tres días completos en la misma semana.', 540, 3],
        ] as $i => [$name, $description, $price, $sessions]) {
            $service = Service::query()->create([
                'category' => 'daycare', 'name' => $name, 'description' => $description, 'sessions' => $sessions,
                'sort_order' => $i + 1, 'image' => 'images/guarderia.png',
            ]);
            $this->prices($service, array_fill_keys(array_keys(Service::SIZES), $price));
        }

        $this->offers($hotel, Service::query()->where('name', 'Baño')->firstOrFail());
        $this->products();
        $this->site();
    }

    /** @param  array<string, int>  $prices */
    private function prices(Service $service, array $prices): void
    {
        foreach ($prices as $size => $price) {
            $service->prices()->create(['size' => $size, 'long_hair' => false, 'price' => $price]);
        }
    }

    private function offers(Service $hotel, Service $bath): void
    {
        foreach ([
            ['Una semana de hotel', '10 % de descuento desde 7 noches.', $hotel, 7, 10],
            ['Un mes de hotel', '20 % de descuento desde 30 noches.', $hotel, 30, 20],
            ['2 baños al mes', '10 % de descuento al reservar dos baños en el mismo mes.', $bath, 2, 10],
            ['3 baños al mes', '15 % de descuento al reservar tres baños en el mismo mes.', $bath, 3, 15],
            ['4 baños al mes', '20 % de descuento al reservar cuatro baños en el mismo mes.', $bath, 4, 20],
        ] as [$name, $description, $service, $min, $value]) {
            Offer::query()->create([
                'name' => $name, 'description' => $description, 'type' => 'percent', 'value' => $value,
                'scope' => 'service', 'service_id' => $service->id, 'min_quantity' => $min,
            ]);
        }

        // De muestra y apagado: actívalo desde Cupones cuando quieras usarlo.
        Coupon::query()->create([
            'code' => 'BIENVENIDO', 'description' => 'Cupón de muestra', 'type' => 'percent', 'value' => 10,
            'max_uses_per_customer' => 1, 'is_active' => false,
        ]);
    }

    private function products(): void
    {
        foreach ([['Capuchino', 50, 70], ['Latte', 50, 70], ['Expresso', 50, 60]] as [$name, $small, $large]) {
            foreach (["$name chico" => $small, "$name grande" => $large] as $label => $price) {
                Product::query()->create(['category' => 'Cafetería', 'name' => $label, 'price' => $price, 'track_stock' => false, 'image' => 'images/cafeteria.png']);
            }
        }

        foreach ([
            ['Premios', 'Paleta de queso chica', 20], ['Premios', 'Paleta de queso grande', 40],
            ['Premios', 'Carnaza chica', 20], ['Premios', 'Carnaza grande', 40],
            ['Premios', 'Smoothie de salmón grande', 80],
            ['Galletas', 'Galletas para mascota (demo)', 60],
            ['Alimento', 'Croquetas adulto 2 kg (demo)', 220],
        ] as [$category, $name, $price]) {
            Product::query()->create([
                'category' => $category, 'name' => $name, 'price' => $price,
                'stock' => 20, 'min_stock' => 5, 'image' => 'images/productos.png',
            ]);
        }
    }

    private function site(): void
    {
        Banner::query()->create([
            'title' => 'Hotel, estética y guardería en un mismo lugar',
            'description' => 'Hospedaje seguro y cómodo, baños, cortes y deslanados, y un espacio para jugar y socializar. Un trato amoroso y profesional que hará sentir a tu compañero como en casa.',
            'button_text' => 'Reservar ahora', 'button_url' => '/reservar', 'sort_order' => 1,
        ]);

        AboutPage::current()->update([
            'title' => 'Acerca de AmoraBambora',
            'text' => 'AmoraBambora es un espacio integral para el cuidado y bienestar de tu mascota, que combina hotel, estética y guardería en un mismo lugar; ofrecemos hospedaje seguro y cómodo, servicios de estética como baños, cortes y deslanados, además de una guardería donde podrá jugar y socializar durante el día, todo con un trato amoroso y profesional que hará sentir a tu compañero como en casa.',
            'mission' => 'Dar a cada mascota un cuidado seguro, limpio y cariñoso.',
            'vision' => 'Ser el lugar de confianza de las familias con mascotas.',
            'objectives' => "Atender a cada mascota según su tamaño y carácter.\nMantener informada a su familia.\nOfrecer precios claros desde el principio.",
        ]);
    }
}
