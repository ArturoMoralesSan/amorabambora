<?php

namespace App\Models\Concerns;

use App\Models\GalleryImage;
use App\Support\PublicUpload;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\UploadedFile;

/**
 * Galería de fotos, además de la imagen principal del registro.
 */
trait HasGallery
{
    public static function bootHasGallery(): void
    {
        // Uno por uno, para que también se borren los archivos.
        static::deleted(fn (self $record) => $record->gallery()->get()->each->delete());
    }

    public function gallery(): MorphMany
    {
        return $this->morphMany(GalleryImage::class, 'imageable')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Fotos reales para el sitio: primero la principal y luego la galería.
     * Los dibujos de muestra (public/images) no cuentan; con la lista vacía el sitio usa su icono de siempre.
     *
     * @return array<int, string>
     */
    public function photos(): array
    {
        return collect([$this->image])
            ->filter(fn (?string $path) => $path && str_starts_with($path, 'uploads/'))
            ->concat($this->gallery->pluck('image'))
            ->values()->all();
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<int, int|string>  $remove
     */
    public function syncGallery(array $files, array $remove): void
    {
        if ($remove) {
            $this->gallery()->whereKey($remove)->get()->each->delete();
        }

        $order = (int) $this->gallery()->max('sort_order');

        foreach ($files as $file) {
            $this->gallery()->create([
                'image' => PublicUpload::store($file, $this->getTable()),
                'sort_order' => ++$order,
            ]);
        }
    }
}
