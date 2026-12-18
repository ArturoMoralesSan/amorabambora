const MAX_SIDE = 1920;

/**
 * Reduce la foto antes de subirla: las del celular pesan varios MB y el hosting puede rechazarlas.
 * Si el navegador no puede, o no se gana nada, se manda la original.
 */
export const shrink = async (file: File): Promise<File> => {
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d')!.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        // WebP conserva la transparencia de los PNG.
        const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, type, 0.85));

        if (!blob || blob.type !== type || blob.size >= file.size) {
            return file;
        }

        return new File([blob], file.name.replace(/\.\w+$/, '') + (type === 'image/jpeg' ? '.jpg' : '.webp'), { type });
    } catch {
        return file;
    }
};
