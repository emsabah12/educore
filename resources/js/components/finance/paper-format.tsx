import { Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';

/*
 * Pilihan kertas untuk kuitansi & slip tabungan (PRD-003 §21.2, UX-4b): A4 biasa, atau struk printer termal
 * 58 mm / 80 mm. Pilihan diingat di browser ini (perangkat kasir) dan dicetak lewat dialog cetak browser.
 */

export type PaperFormat = 'A4' | '58' | '80';

const STORAGE_KEY = 'educore.finance.paper';

const OPTIONS: { value: PaperFormat; label: string }[] = [
    { value: 'A4', label: 'A4' },
    { value: '58', label: 'Struk 58 mm' },
    { value: '80', label: 'Struk 80 mm' },
];

function stored(): PaperFormat {
    try {
        const value = window.localStorage.getItem(STORAGE_KEY);

        return value === '58' || value === '80' ? value : 'A4';
    } catch {
        return 'A4';
    }
}

export function usePaperFormat(): [PaperFormat, (format: PaperFormat) => void] {
    const [format, setFormat] = useState<PaperFormat>(stored);

    const choose = (next: PaperFormat) => {
        setFormat(next);

        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Penyimpanan browser tidak tersedia: pilihan berlaku sampai halaman ditutup.
        }
    };

    return [format, choose];
}

/** Baris atas halaman cetak: kembali, pilihan kertas, tombol cetak. Tidak ikut tercetak. */
export function PaperToolbar({
    backUrl,
    backLabel,
    format,
    onFormatChange,
    sheetLabel = 'A4',
}: {
    backUrl: string;
    backLabel: string;
    format: PaperFormat;
    onFormatChange: (format: PaperFormat) => void;
    /** Nama kertas lembar biasa; surat izin asrama memakai "A5" (DM-9b). */
    sheetLabel?: string;
}) {
    return (
        <div className="space-y-2 print:hidden">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Link
                    href={backUrl}
                    className="inline-flex items-center gap-1 text-sm font-medium underline underline-offset-4"
                >
                    <ArrowLeft className="size-4" />
                    {backLabel}
                </Link>
                <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex h-12 items-center gap-2 rounded-md bg-primary px-6 text-base font-medium text-primary-foreground hover:bg-primary-active"
                >
                    <Printer className="size-4" />
                    {format === 'A4' ? 'Cetak / simpan PDF' : 'Cetak struk'}
                </button>
            </div>
            <div
                role="radiogroup"
                aria-label="Ukuran kertas"
                className="flex flex-wrap items-center gap-2 text-sm"
            >
                <span className="text-neutral-600">Kertas:</span>
                {OPTIONS.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        role="radio"
                        aria-checked={format === option.value}
                        onClick={() => onFormatChange(option.value)}
                        className={
                            format === option.value
                                ? 'rounded-md border border-primary bg-primary/10 px-3 py-1.5 font-medium text-primary'
                                : 'rounded-md border px-3 py-1.5 text-neutral-700 hover:bg-neutral-100'
                        }
                    >
                        {option.value === 'A4' ? sheetLabel : option.label}
                    </button>
                ))}
            </div>
            {format !== 'A4' && (
                <p className="text-xs text-neutral-600">
                    Di dialog cetak pilih printer struk dan ukuran kertasnya (
                    {format} mm), margin <em>Tidak ada</em>, skala 100%.
                </p>
            )}
        </div>
    );
}

/**
 * Struk termal: satu kolom, huruf monospace, lebar area cetak 48 mm (kertas 58) / 72 mm (kertas 80).
 * Di layar tampil sebagai pratinjau selebar kertas.
 */
export function ThermalSheet({
    format,
    children,
}: {
    format: '58' | '80';
    children: React.ReactNode;
}) {
    return (
        <>
            {/* Tanpa margin halaman: ukuran kertas mengikuti pengaturan printer struk. */}
            <style>{'@page { margin: 0; }'}</style>
            <div className="flex justify-center print:block">
                <article
                    data-paper={format}
                    className={`relative space-y-2 border border-dashed bg-white p-2 font-mono leading-snug text-black print:border-0 print:p-0 ${
                        format === '58'
                            ? 'w-[48mm] text-[10px]'
                            : 'w-[72mm] text-[12px]'
                    }`}
                >
                    {children}
                </article>
            </div>
        </>
    );
}

/** Garis putus-putus pemisah bagian struk. */
export function ThermalRule() {
    return <hr className="border-t border-dashed border-black" />;
}

/** Baris label – nilai rata kiri/kanan; teks panjang turun baris. */
export function ThermalRow({
    label,
    value,
    strong = false,
}: {
    label: string;
    value: string;
    strong?: boolean;
}) {
    return (
        <div
            className={`flex justify-between gap-2 ${strong ? 'font-bold' : ''}`}
        >
            <span className="min-w-0 break-words">{label}</span>
            <span className="shrink-0 text-right tabular-nums">{value}</span>
        </div>
    );
}

/** QR cek keaslian di kaki struk. */
export function ThermalQr({ url, qr }: { url: string; qr: string }) {
    return (
        <div className="flex flex-col items-center gap-1 pt-1 text-center">
            <img
                src={qr}
                alt="QR cek keaslian dokumen"
                className="h-auto w-[26mm]"
            />
            <p className="font-sans text-[9px] leading-tight">
                Pindai untuk cek keaslian
            </p>
            <p className="text-[8px] leading-tight break-all">{url}</p>
        </div>
    );
}
