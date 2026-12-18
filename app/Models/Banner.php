<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    /** Páginas del sitio que pueden llevar hero. */
    public const PAGES = [
        'home' => 'Inicio',
        'services' => 'Servicios y precios',
        'products' => 'Productos',
        'offers' => 'Ofertas',
        'about' => 'Acerca de',
        'booking' => 'Reservar',
    ];

    protected $fillable = [
        'page',
        'title',
        'description',
        'image',
        'button_text',
        'button_url',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return Collection<int, self> */
    public static function forPage(string $page): Collection
    {
        return static::query()->active()->where('page', $page)->orderBy('sort_order')->orderBy('id')->get();
    }
}
