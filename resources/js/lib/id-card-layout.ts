/**
 * Format letak kartu identitas (PRD-012 KT-2 §4.2–4.3): lanskap 85,6 × 54 mm. Dipakai bersama oleh tampilan
 * kartu cetak dan panduan letak yang diunduh pendesain, supaya posisinya selalu sama. Satuan: milimeter.
 */

export const CARD_WIDTH = 85.6;
export const CARD_HEIGHT = 54;

/** Piksel desain yang disarankan (300 dpi). */
export const DESIGN_WIDTH_PX = 1011;
export const DESIGN_HEIGHT_PX = 638;

export type Box = { x: number; y: number; w: number; h: number };

export const LAYOUT = {
    /** Area bebas desain: logo, nama lembaga, judul kartu. */
    header: { x: 0, y: 0, w: CARD_WIDTH, h: 12 },
    photo: { x: 4, y: 14, w: 21, h: 28 },
    name: { x: 28, y: 14, w: 54, h: 9 },
    /** Tiga baris keterangan (nomor induk, NISN, kelas/jabatan). */
    rows: { x: 28, y: 24, w: 37, h: 13.5 },
    qr: { x: 67, y: 34.5, w: 15, h: 15 },
    validity: { x: 28, y: 45.5, w: 37, h: 4 },
} satisfies Record<string, Box>;

export const GUIDE_LABELS: Record<keyof typeof LAYOUT, string> = {
    header: 'Area desain bebas: logo, nama lembaga, judul kartu',
    photo: 'Foto 3:4',
    name: 'Nama (maks. 2 baris)',
    rows: 'Nomor induk · NISN · Kelas/Jabatan',
    qr: 'QR',
    validity: 'Berlaku s.d. …',
};

/**
 * Gambar panduan letak (PNG 1011 × 638) untuk dipakai sebagai lapisan acuan di CorelDRAW/Canva.
 */
export async function guideImage(): Promise<Blob | null> {
    const scale = DESIGN_WIDTH_PX / CARD_WIDTH;
    const canvas = document.createElement('canvas');
    canvas.width = DESIGN_WIDTH_PX;
    canvas.height = DESIGN_HEIGHT_PX;
    const context = canvas.getContext('2d');

    if (!context) {
        return null;
    }

    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);

    // Batas aman cetak 2 mm dari tepi.
    context.setLineDash([12, 8]);
    context.strokeStyle = '#d93a3f';
    context.lineWidth = 2;
    context.strokeRect(
        2 * scale,
        2 * scale,
        (CARD_WIDTH - 4) * scale,
        (CARD_HEIGHT - 4) * scale,
    );
    context.setLineDash([]);

    for (const key of Object.keys(LAYOUT) as (keyof typeof LAYOUT)[]) {
        const box = LAYOUT[key];
        const x = box.x * scale;
        const y = box.y * scale;
        const w = box.w * scale;
        const h = box.h * scale;
        context.fillStyle =
            key === 'header'
                ? 'rgba(90,107,242,0.12)'
                : 'rgba(90,107,242,0.22)';
        context.fillRect(x, y, w, h);
        context.strokeStyle = '#5a6bf2';
        context.lineWidth = 3;
        context.strokeRect(x, y, w, h);
        context.fillStyle = '#26285a';
        context.font = `600 ${key === 'qr' ? 22 : 26}px Inter, Arial, sans-serif`;
        context.textBaseline = 'top';
        wrapText(context, GUIDE_LABELS[key], x + 10, y + 10, w - 20, 30);
    }

    context.fillStyle = '#6d6777';
    context.font = '500 20px Inter, Arial, sans-serif';
    context.textBaseline = 'bottom';
    context.fillText(
        'Educore · format letak kartu 85,6 × 54 mm · garis merah = batas aman cetak',
        12,
        DESIGN_HEIGHT_PX - 8,
    );

    return new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
}

function wrapText(
    context: CanvasRenderingContext2D,
    text: string,
    x: number,
    y: number,
    maxWidth: number,
    lineHeight: number,
) {
    const words = text.split(' ');
    let line = '';
    let top = y;

    for (const word of words) {
        const next = line ? `${line} ${word}` : word;

        if (context.measureText(next).width > maxWidth && line) {
            context.fillText(line, x, top);
            line = word;
            top += lineHeight;
        } else {
            line = next;
        }
    }

    if (line) {
        context.fillText(line, x, top);
    }
}
