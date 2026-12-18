<?php

namespace App\Models;

use App\Support\PublicUpload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Foto de la galería de un servicio o producto.
 */
class GalleryImage extends Model
{
    /** Fotos por galería, sin contar la imagen principal. */
    public const MAX = 12;

    protected $fillable = [
        'image',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleted(fn (self $photo) => PublicUpload::delete($photo->image));
    }

    public function imageable(): MorphTo
    {
        return $this->morphTo();
    }
}
