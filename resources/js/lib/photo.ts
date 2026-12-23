/**
 * Pengolah foto di peramban (PRD-012 KT-1): potong tengah 3:4, perkecil ke maks. 600 × 800 px, simpan ulang
 * sebagai JPEG ±60 KB. Foto HP (3–8 MB) jadi muat batas unggah server, dan simpan ulang lewat kanvas membuang
 * metadata (EXIF, lokasi GPS). Arah foto (EXIF orientation) diikuti oleh peramban saat gambar dibaca.
 */

export const PHOTO_WIDTH = 600;
export const PHOTO_HEIGHT = 800;
const ACCEPTED = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/heic',
    'image/heif',
];

export class PhotoError extends Error {}

export function isImageFile(file: File): boolean {
    return (
        ACCEPTED.includes(file.type) ||
        /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name)
    );
}

async function loadBitmap(file: File): Promise<ImageBitmap> {
    try {
        return await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
    } catch {
        throw new PhotoError(
            'Foto tidak bisa dibaca. Pakai file JPG, PNG, atau WEBP.',
        );
    }
}

export async function preparePhoto(file: File): Promise<Blob> {
    if (!isImageFile(file)) {
        throw new PhotoError('File ini bukan gambar.');
    }

    const bitmap = await loadBitmap(file);
    const { width, height } = bitmap;

    if (Math.min(width, height) < 150) {
        bitmap.close();

        throw new PhotoError('Foto terlalu kecil (minimal 150 piksel).');
    }

    // Potong tengah ke rasio 3:4.
    let cropWidth = width;
    let cropHeight = Math.round((width * 4) / 3);

    if (cropHeight > height) {
        cropHeight = height;
        cropWidth = Math.round((height * 3) / 4);
    }

    const sx = Math.round((width - cropWidth) / 2);
    const sy = Math.round((height - cropHeight) / 2);
    const targetWidth = Math.min(PHOTO_WIDTH, cropWidth);
    const targetHeight = Math.round((targetWidth * 4) / 3);

    const canvas = document.createElement('canvas');
    canvas.width = targetWidth;
    canvas.height = targetHeight;
    const context = canvas.getContext('2d');

    if (!context) {
        bitmap.close();

        throw new PhotoError('Peramban ini tidak bisa mengolah foto.');
    }

    // Latar putih untuk PNG transparan.
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, targetWidth, targetHeight);
    context.imageSmoothingQuality = 'high';
    context.drawImage(
        bitmap,
        sx,
        sy,
        cropWidth,
        cropHeight,
        0,
        0,
        targetWidth,
        targetHeight,
    );
    bitmap.close();

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.85),
    );

    if (!blob) {
        throw new PhotoError('Foto gagal diolah. Coba foto lain.');
    }

    return blob;
}

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Kirim satu foto (sudah diolah) ke alamat simpan foto; dipakai unggah massal. Mengembalikan pesan galat dari
 * server bila ditolak.
 */
export async function uploadPhoto(url: string, photo: Blob): Promise<void> {
    const body = new FormData();
    body.append('photo', photo, 'foto.jpg');

    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
            },
        });
    } catch {
        throw new PhotoError('Gangguan jaringan. Coba lagi.');
    }

    if (response.ok) {
        return;
    }

    let message = `Gagal disimpan (kode ${response.status}).`;

    try {
        const data = (await response.json()) as {
            message?: string;
            errors?: Record<string, string[]>;
        };
        message = data.errors?.photo?.[0] ?? data.message ?? message;
    } catch {
        // Bukan JSON (mis. halaman galat): pakai pesan umum.
    }

    if (response.status === 419) {
        message = 'Sesi habis. Muat ulang halaman lalu coba lagi.';
    }

    throw new PhotoError(message);
}

/**
 * Foto laporan kerusakan (PRD-013 §10.1, IV-6a): tanpa potong, sisi terpanjang diperkecil ke `maxSide` px lalu
 * disimpan ulang JPEG (±200–400 KB). Hemat kuota HP saat mengunggah dan membuang metadata (EXIF, lokasi GPS).
 */
export async function prepareReportPhoto(
    file: File,
    maxSide = 1600,
): Promise<File> {
    if (!isImageFile(file)) {
        throw new PhotoError(`${file.name} bukan gambar.`);
    }

    const bitmap = await loadBitmap(file);
    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
    const width = Math.max(1, Math.round(bitmap.width * scale));
    const height = Math.max(1, Math.round(bitmap.height * scale));
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');

    if (!context) {
        bitmap.close();

        throw new PhotoError('Peramban ini tidak bisa mengolah foto.');
    }

    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, width, height);
    context.imageSmoothingQuality = 'high';
    context.drawImage(bitmap, 0, 0, width, height);
    bitmap.close();

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.82),
    );

    if (!blob) {
        throw new PhotoError('Foto gagal diolah. Coba foto lain.');
    }

    return new File([blob], 'foto.jpg', { type: 'image/jpeg' });
}
