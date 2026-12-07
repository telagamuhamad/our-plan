/**
 * Kompres foto di HP sebelum diunggah (REVAMP_PLAN 6): sisi terpanjang maks. 2048px,
 * WebP (atau JPEG bila browser tidak bisa membuat WebP), kualitas 0.82.
 * Hemat kuota pasangan; server tetap mengecilkan ulang dan membuang EXIF.
 * Bila browser tidak mampu (atau hasilnya justru lebih besar), file asli yang dipakai.
 */
export async function compressImage(file: File, maxSide = 2048, quality = 0.82): Promise<File> {
    if (!file.type.startsWith('image/') || file.type === 'image/gif' || typeof createImageBitmap !== 'function') {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
        const width = Math.round(bitmap.width * scale);
        const height = Math.round(bitmap.height * scale);

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d');
        if (!context) return file;

        context.drawImage(bitmap, 0, 0, width, height);
        bitmap.close();

        const blob = await toBlob(canvas, 'image/webp', quality) ?? (await toBlob(canvas, 'image/jpeg', quality));
        if (!blob || blob.size >= file.size) return file;

        const extension = blob.type === 'image/webp' ? 'webp' : 'jpg';
        const name = file.name.replace(/\.[^.]+$/, '') || 'foto';

        return new File([blob], `${name}.${extension}`, { type: blob.type, lastModified: Date.now() });
    } catch {
        return file;
    }
}

function toBlob(canvas: HTMLCanvasElement, type: string, quality: number): Promise<Blob | null> {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob && blob.type === type ? blob : null), type, quality);
    });
}
