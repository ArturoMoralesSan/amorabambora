<?php

namespace App\Http\Controllers\Admin;

use App\Models\GalleryImage;
use App\Models\Service;
use App\Support\PublicUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class ServiceController extends CatalogController
{
    protected string $model = Service::class;

    protected string $module = 'services';

    protected string $title = 'Servicios';

    protected string $subtitle = 'Hotel, estética y guardería, con sus precios por tamaño.';

    protected string $createLabel = 'Nuevo servicio';

    protected function query(): Builder
    {
        return Service::query()->with('prices')->orderBy('category')->orderBy('sort_order')->orderBy('id');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'image', 'label' => '', 'type' => 'image'],
            ['key' => 'name', 'label' => 'Servicio'],
            ['key' => 'category', 'label' => 'Área'],
            ['key' => 'range', 'label' => 'Precios'],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'active'],
        ];
    }

    protected function row(Model $record): array
    {
        /** @var Service $record */
        $min = $record->prices->min('price');
        $max = $record->prices->max('price');

        return [
            ...$record->only(['image', 'name', 'is_active']),
            'category' => Service::CATEGORIES[$record->category] ?? $record->category,
            'range' => $min === null ? 'Sin precios' : ($min === $max ? '$'.number_format($min) : '$'.number_format($min).' – $'.number_format($max)),
        ];
    }

    protected function fields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true],
            ['key' => 'category', 'label' => 'Área', 'type' => 'select', 'options' => Service::CATEGORIES, 'default' => 'grooming', 'half' => true, 'help' => 'Define el cupo y cómo se reserva: por noches, por cita o por día.'],
            ['key' => 'sessions', 'label' => 'Días que incluye', 'type' => 'number', 'default' => 1, 'half' => true, 'showIf' => ['category' => ['daycare']], 'help' => 'Para paquetes: 3 = tres visitas en la misma semana.'],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'textarea'],
            ['key' => 'prices', 'label' => 'Precios', 'type' => 'prices', 'sizes' => Service::SIZES, 'default' => (object) [], 'help' => 'Deja vacío un tamaño si no lo atiendes. Si no pones precio de pelo largo se usa el normal.'],
            ['key' => 'image', 'label' => 'Imagen principal', 'type' => 'image'],
            ['key' => 'gallery', 'label' => 'Galería de fotos', 'type' => 'gallery', 'max' => GalleryImage::MAX, 'help' => 'Se ven en el sitio al tocar la foto. Sin fotos se muestra el icono de siempre.'],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'number', 'default' => 0, 'half' => true],
            ['key' => 'is_active', 'label' => 'Disponible para reservar', 'type' => 'switch', 'default' => true],
        ];
    }

    protected function values(Model $record): array
    {
        /** @var Service $record */
        return [
            ...$record->only(['name', 'category', 'sessions', 'description', 'image', 'gallery', 'sort_order', 'is_active']),
            'prices' => (object) $record->prices->mapWithKeys(fn ($p) => [$p->size.($p->long_hair ? '_long' : '') => $p->price])->all(),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(Service::CATEGORIES))],
            'sessions' => ['required', 'integer', 'min:1', 'max:7'],
            'description' => ['nullable', 'string', 'max:1000'],
            'prices' => ['nullable', 'array'],
            'prices.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'image' => PublicUpload::RULES,
            ...$this->galleryRules($record),
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ];
    }

    protected function saved(Model $record, array $data): void
    {
        /** @var Service $record */
        $record->prices()->delete();

        foreach (array_keys(Service::SIZES) as $size) {
            foreach ([$size => false, "{$size}_long" => true] as $key => $long) {
                if (filled($price = $data['prices'][$key] ?? null)) {
                    $record->prices()->create(['size' => $size, 'long_hair' => $long, 'price' => $price]);
                }
            }
        }
    }
}
