<?php

namespace App\Http\Controllers\Admin;

use App\Models\Offer;
use App\Models\Product;
use App\Models\Service;
use App\Support\PublicUpload;
use Illuminate\Database\Eloquent\Model;

class OfferController extends CatalogController
{
    private const SCOPES = [
        'all' => 'Todo',
        'category' => 'Un área o categoría',
        'service' => 'Un servicio',
        'product' => 'Un producto',
    ];

    protected string $model = Offer::class;

    protected string $module = 'offers';

    protected string $title = 'Ofertas y descuentos';

    protected string $subtitle = 'Se aplican solas. Si varias coinciden, se usa la que más le conviene al cliente.';

    protected string $createLabel = 'Nueva oferta';

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Oferta'],
            ['key' => 'value', 'label' => 'Descuento'],
            ['key' => 'applies', 'label' => 'Aplica a'],
            ['key' => 'min_quantity', 'label' => 'Desde (cantidad)'],
            ['key' => 'dates', 'label' => 'Vigencia'],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'active'],
        ];
    }

    protected function row(Model $record): array
    {
        /** @var Offer $record */
        return [
            ...$record->only(['name', 'min_quantity', 'is_active']),
            'value' => self::value($record),
            'applies' => match ($record->scope) {
                'category' => Service::CATEGORIES[$record->category] ?? $record->category,
                'service' => $record->service?->name,
                'product' => $record->product?->name,
                default => 'Todo',
            },
            'dates' => self::dates($record),
        ];
    }

    protected function fields(): array
    {
        $categories = Service::CATEGORIES + Product::query()->distinct()->orderBy('category')->pluck('category', 'category')->all();

        return [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'textarea'],
            ['key' => 'type', 'label' => 'Tipo de descuento', 'type' => 'select', 'options' => ['percent' => 'Porcentaje', 'fixed' => 'Cantidad fija ($)'], 'default' => 'percent', 'half' => true],
            ['key' => 'value', 'label' => 'Descuento', 'type' => 'money', 'required' => true, 'half' => true],
            ['key' => 'scope', 'label' => 'Aplica a', 'type' => 'select', 'options' => self::SCOPES, 'default' => 'all', 'half' => true],
            ['key' => 'category', 'label' => 'Área o categoría', 'type' => 'select', 'options' => $categories, 'showIf' => ['scope' => ['category']], 'half' => true],
            ['key' => 'service_id', 'label' => 'Servicio', 'type' => 'select', 'options' => (object) Service::query()->orderBy('name')->pluck('name', 'id')->all(), 'showIf' => ['scope' => ['service']], 'half' => true],
            ['key' => 'product_id', 'label' => 'Producto', 'type' => 'select', 'options' => (object) Product::query()->orderBy('name')->pluck('name', 'id')->all(), 'showIf' => ['scope' => ['product']], 'half' => true],
            ['key' => 'min_quantity', 'label' => 'Cantidad mínima', 'type' => 'number', 'default' => 1, 'half' => true, 'help' => 'Noches de hotel, citas, días o piezas.'],
            ['key' => 'starts_on', 'label' => 'Empieza', 'type' => 'date', 'half' => true],
            ['key' => 'ends_on', 'label' => 'Termina', 'type' => 'date', 'half' => true, 'help' => 'Déjalo vacío si es permanente.'],
            ['key' => 'image', 'label' => 'Imagen', 'type' => 'image'],
            ['key' => 'show_on_site', 'label' => 'Anunciar en el sitio', 'type' => 'switch', 'default' => true],
            ['key' => 'is_active', 'label' => 'Activa', 'type' => 'switch', 'default' => true],
        ];
    }

    protected function values(Model $record): array
    {
        return [
            ...parent::values($record),
            'starts_on' => $record->starts_on?->toDateString(),
            'ends_on' => $record->ends_on?->toDateString(),
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'gt:0', request('type') === 'percent' ? 'max:100' : 'max:99999'],
            'scope' => ['required', 'in:'.implode(',', array_keys(self::SCOPES))],
            'category' => ['nullable', 'required_if:scope,category', 'string', 'max:60'],
            'service_id' => ['nullable', 'required_if:scope,service', 'exists:services,id'],
            'product_id' => ['nullable', 'required_if:scope,product', 'exists:products,id'],
            'min_quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'image' => PublicUpload::RULES,
            'show_on_site' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    public static function value(Model $record): string
    {
        return $record->type === 'percent' ? ((float) $record->value).' %' : '$'.number_format($record->value, 2);
    }

    public static function dates(Model $record): string
    {
        $from = $record->starts_on?->format('d/m/Y');
        $to = $record->ends_on?->format('d/m/Y');

        return match (true) {
            $from && $to => "$from al $to",
            (bool) $from => "Desde $from",
            (bool) $to => "Hasta $to",
            default => 'Permanente',
        };
    }
}
