/**
 * POST JSON ke server dengan cookie sesi & token XSRF (pola unggah foto). Dipakai simpan otomatis lembar opname
 * (PRD-013 §12.4). Melempar Error berisi pesan dari server bila ditolak.
 */
export async function postJson<T>(
    url: string,
    body: Record<string, unknown>,
): Promise<T> {
    let response: Response;

    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify(body),
        });
    } catch {
        throw new Error('Gangguan jaringan. Periksa sinyal lalu coba lagi.');
    }

    if (response.ok) {
        return (await response.json()) as T;
    }

    let message = `Gagal disimpan (kode ${response.status}).`;

    if (response.status === 419) {
        message = 'Sesi masuk kedaluwarsa. Muat ulang halaman.';
    } else if (response.status === 403) {
        message = 'Anda tidak berhak mengisi lembar ini.';
    }

    try {
        const data = (await response.json()) as { message?: string };
        message =
            response.status === 422 && data.message ? data.message : message;
    } catch {
        // Bukan JSON: pakai pesan umum.
    }

    throw new Error(message);
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}
