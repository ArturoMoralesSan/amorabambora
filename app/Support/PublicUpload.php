<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Guarda imágenes directamente en public/uploads (sin storage ni enlace simbólico),
 * para que funcione en hosting compartido sin terminal.
 *
 * La ruta que se guarda en la base es relativa a public: "uploads/banners/abc.jpg".
 */
class PublicUpload
{
    public const RULES = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'];

    public static function store(UploadedFile $file, string $directory): string
    {
        $path = 'uploads/'.trim($directory, '/');
        $name = $file->hashName(); // nombre aleatorio; la extensión sale del contenido

        $file->move(public_path($path), $name);

        return $path.'/'.$name;
    }

    /** Sube la nueva imagen (si viene) y borra la anterior. Devuelve la ruta a guardar. */
    public static function replace(?UploadedFile $file, ?string $current, string $directory): ?string
    {
        if (! $file) {
            return $current;
        }

        $new = self::store($file, $directory);
        self::delete($current);

        return $new;
    }

    public static function delete(?string $path): void
    {
        // Las imágenes de muestra (public/images) no se tocan.
        if ($path && str_starts_with($path, 'uploads/') && ! str_contains($path, '..') && is_file(public_path($path))) {
            @unlink(public_path($path));
        }
    }
}
