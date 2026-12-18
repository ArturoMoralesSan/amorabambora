<?php

namespace App\Http\Controllers\Admin;

use App\Models\Banner;
use App\Support\PublicUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class BannerController extends CatalogController
{
    protected string $model = Banner::class;

    protected string $module = 'banners';

    protected string $title = 'Banners (heros)';

    protected string $subtitle = 'Portadas grandes de cada página del sitio. Si una página tiene varias, van rotando.';

    protected string $createLabel = 'Nuevo hero';

    protected array $searchable = ['title'];

    protected function query(): Builder
    {
        return Banner::query()->orderBy('page')->orderBy('sort_order')->orderBy('id');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'image', 'label' => 'Imagen', 'type' => 'image'],
            ['key' => 'title', 'label' => 'Título'],
            ['key' => 'page', 'label' => 'Página'],
            ['key' => 'sort_order', 'label' => 'Orden'],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'active'],
        ];
    }

    protected function row(Model $record): array
    {
        /** @var Banner $record */
        return [
            ...$record->only(['image', 'title', 'sort_order', 'is_active']),
            'page' => Banner::PAGES[$record->page] ?? $record->page,
        ];
    }

    protected function fields(): array
    {
        return [
            ['key' => 'page', 'label' => 'Página donde aparece', 'type' => 'select', 'options' => Banner::PAGES, 'default' => 'home', 'half' => true],
            ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'required' => true],
            ['key' => 'description', 'label' => 'Texto', 'type' => 'textarea'],
            ['key' => 'image', 'label' => 'Imagen', 'type' => 'image', 'help' => 'Horizontal, de preferencia 1600 × 700 px. Si no subes una, se muestra la mascota.'],
            ['key' => 'button_text', 'label' => 'Texto del botón', 'type' => 'text', 'half' => true],
            ['key' => 'button_url', 'label' => 'Enlace del botón', 'type' => 'text', 'half' => true, 'help' => 'Por ejemplo /reservar o https://…'],
            ['key' => 'sort_order', 'label' => 'Orden', 'type' => 'number', 'default' => 0, 'half' => true],
            ['key' => 'is_active', 'label' => 'Visible en el sitio', 'type' => 'switch', 'default' => true],
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'page' => ['sometimes', 'required', Rule::in(array_keys(Banner::PAGES))],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'image' => PublicUpload::RULES,
            'button_text' => ['nullable', 'string', 'max:60'],
            'button_url' => ['nullable', 'string', 'max:255', 'regex:/^(\/|https?:\/\/)/i'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
        ];
    }
}
