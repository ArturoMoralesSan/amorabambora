<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Contenido de la página pública "Acerca" (registro único).
 */
class AboutPage extends Model
{
    protected $fillable = [
        'title',
        'text',
        'mission',
        'vision',
        'objectives',
    ];

    public function images(): HasMany
    {
        return $this->hasMany(AboutPageImage::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** Devuelve el registro de la página (lo crea vacío si no existe). */
    public static function current(): self
    {
        return static::query()->oldest('id')->firstOrCreate([]);
    }
}
