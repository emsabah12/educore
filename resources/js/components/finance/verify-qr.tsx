/**
 * QR cek keaslian di kuitansi & slip tabungan (UX-4a). Gambar QR dibuat server (SVG data URI), jadi tidak ada
 * HTML mentah atau skrip pihak ketiga di halaman cetak.
 */
export function VerifyQr({ url, qr }: { url: string; qr: string }) {
    return (
        <div className="flex max-w-64 items-end gap-2">
            <img
                src={qr}
                alt="QR cek keaslian dokumen"
                className="size-20 shrink-0"
            />
            <div className="space-y-0.5 text-[10px] leading-tight text-neutral-600">
                <p className="font-medium text-black">
                    Pindai untuk cek keaslian
                </p>
                <p className="font-mono break-all">{url}</p>
            </div>
        </div>
    );
}
