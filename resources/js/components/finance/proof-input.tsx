import { useState } from 'react';
import type { ChangeEvent } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { isImageFile, PhotoError, prepareReportPhoto } from '@/lib/photo';

/**
 * Isian bukti pengeluaran (PDF atau foto). Foto diperkecil di peramban sebelum dikirim, karena foto HP biasanya
 * melebihi batas unggah server; PDF dikirim apa adanya.
 */
export function ProofInput({
    id,
    label,
    hint,
    fileKb,
    required = false,
    error,
}: {
    id: string;
    label: string;
    hint?: string;
    fileKb: number;
    required?: boolean;
    error?: string;
}) {
    const [problem, setProblem] = useState<string | null>(null);
    const [preparing, setPreparing] = useState(false);

    const prepare = async (event: ChangeEvent<HTMLInputElement>) => {
        const input = event.currentTarget;
        const file = input.files?.[0];
        setProblem(null);
        input.setCustomValidity('');

        if (!file) {
            return;
        }

        if (!isImageFile(file)) {
            if (file.size > fileKb * 1024) {
                input.value = '';
                setProblem(`Ukuran file maksimal ${fileKb / 1024} MB.`);
            }

            return;
        }

        // Menahan pengiriman form selama fotonya masih diolah.
        input.setCustomValidity('Tunggu, foto sedang disiapkan.');
        setPreparing(true);

        try {
            const photo = await prepareReportPhoto(file);

            // Pengguna sempat memilih file lain: biarkan proses yang terbaru.
            if (input.files?.[0] !== file) {
                return;
            }

            const transfer = new DataTransfer();
            transfer.items.add(photo);
            input.files = transfer.files;
        } catch (caught) {
            input.value = '';
            setProblem(
                caught instanceof PhotoError
                    ? caught.message
                    : 'Foto gagal diolah. Coba foto lain.',
            );
        }

        input.setCustomValidity('');
        setPreparing(false);
    };

    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name="proof"
                type="file"
                accept="image/*,.pdf"
                required={required}
                aria-describedby={hint ? `${id}-hint` : undefined}
                onChange={(event) => void prepare(event)}
            />
            {hint && (
                <p id={`${id}-hint`} className="text-xs text-muted-foreground">
                    {hint}
                </p>
            )}
            {preparing && (
                <p role="status" className="text-xs text-muted-foreground">
                    Menyiapkan foto…
                </p>
            )}
            <InputError message={problem ?? error} />
        </div>
    );
}
