import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';

/**
 * Tombol "Cetak label" (PRD-013 §6.5, IV-2b): form biasa ke tab baru (pola cetak kartu identitas), supaya halaman
 * cetak bisa dicetak tanpa meninggalkan daftar. Server tetap memeriksa izin kelola per aset.
 */
export function PrintLabelsForm({
    assetIds,
    csrfToken,
    back,
    label,
    variant = 'outline',
    size,
    disabled = false,
}: {
    assetIds: string[];
    csrfToken: string;
    /** Alamat halaman ini, untuk tautan kembali di halaman cetak. */
    back: string;
    label: string;
    variant?: 'default' | 'outline';
    size?: 'sm';
    disabled?: boolean;
}) {
    return (
        <form method="post" action="/sarpras/label/cetak" target="_blank">
            <input type="hidden" name="_token" value={csrfToken} />
            <input type="hidden" name="kembali" value={back} />
            {assetIds.map((id) => (
                <input key={id} type="hidden" name="aset[]" value={id} />
            ))}
            <Button
                type="submit"
                variant={variant}
                size={size}
                disabled={disabled || assetIds.length === 0}
            >
                <Printer />
                {label}
            </Button>
        </form>
    );
}
