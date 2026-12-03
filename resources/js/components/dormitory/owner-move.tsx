import { Form } from '@inertiajs/react';
import { ArrowRightLeft, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { textareaClass } from '@/components/dormitory/mutation-forms';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

export type OwnerMove = {
    targets: { value: string; label: string }[];
    reasonMax: number;
};

export type OwnerChange = {
    date: string;
    from: string;
    to: string;
    by: string | null;
    reason: string;
};

type Preview = {
    blockers: string[];
    buildings: number;
    rooms: number;
    residents: number;
    review: number;
    types_matched: number;
    types_created: number;
    kiosks: number;
};

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

/**
 * Pindah asrama ke lembaga pemilik lain (PRD-010 DM-14) + riwayat pemilik, di tab Pengaturan detail asrama.
 */
export function OwnerMoveSection({
    dormitoryId,
    dormitoryName,
    owner,
    move,
    history,
}: {
    dormitoryId: string;
    dormitoryName: string;
    owner: string;
    move: OwnerMove | null;
    history: OwnerChange[];
}) {
    const [open, setOpen] = useState(false);

    if (move === null && history.length === 0) {
        return null;
    }

    return (
        <section className="space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 className="font-medium">Lembaga pemilik</h2>
                    <p className="text-muted-foreground">
                        Sekarang milik {owner}. Pindah pemilik membawa seluruh
                        data asrama (gedung, kamar, penghuni, riwayat).
                    </p>
                </div>
                {move !== null && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setOpen(true)}
                    >
                        <ArrowRightLeft />
                        Pindahkan ke lembaga lain
                    </Button>
                )}
            </div>

            {history.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {history.map((change) => (
                        <li key={change.date} className="space-y-0.5 p-3">
                            <p>
                                {change.from} → {change.to}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {dateFormat.format(new Date(change.date))}
                                {change.by && ` · ${change.by}`} ·{' '}
                                {change.reason}
                            </p>
                        </li>
                    ))}
                </ul>
            )}

            {move !== null && (
                <MoveDialog
                    open={open}
                    onOpenChange={setOpen}
                    dormitoryId={dormitoryId}
                    dormitoryName={dormitoryName}
                    move={move}
                />
            )}
        </section>
    );
}

function MoveDialog({
    open,
    onOpenChange,
    dormitoryId,
    dormitoryName,
    move,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    dormitoryId: string;
    dormitoryName: string;
    move: OwnerMove;
}) {
    const [target, setTarget] = useState('');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (target === '') {
            setPreview(null);
            setProblem(null);

            return;
        }

        const controller = new AbortController();
        setLoading(true);
        fetch(
            `/asrama/${dormitoryId}/pindah-pemilik?${new URLSearchParams({ lembaga: target }).toString()}`,
            {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            },
        )
            .then(async (response) => {
                const data = (await response.json()) as
                    | Preview
                    | { message?: string };

                if (response.ok) {
                    setPreview(data as Preview);
                    setProblem(null);
                } else {
                    setPreview(null);
                    setProblem(
                        ('message' in data && data.message) ||
                            'Pratinjau gagal dimuat.',
                    );
                }
            })
            .catch(() => undefined)
            .finally(() => setLoading(false));

        return () => controller.abort();
    }, [dormitoryId, target]);

    const blocked = preview === null || preview.blockers.length > 0;
    const targetLabel = move.targets.find(
        (option) => option.value === target,
    )?.label;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Pindahkan ${dormitoryName} ke lembaga lain`}
            description="Seluruh data asrama ikut pindah dan tidak lagi terlihat oleh lembaga lama. Tidak ada penghuni yang dikeluarkan."
        >
            <Form
                action={`/asrama/${dormitoryId}/pindah-pemilik`}
                method="post"
                errorBag="dormitory-move"
                onSuccess={() => {
                    setTarget('');
                    onOpenChange(false);
                }}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="move-owner">
                                Lembaga pemilik baru
                            </Label>
                            <select
                                id="move-owner"
                                name="organization_id"
                                className={selectClass}
                                value={target}
                                onChange={(event) =>
                                    setTarget(event.target.value)
                                }
                                required
                            >
                                <option value="">Pilih lembaga</option>
                                {move.targets.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.organization_id} />
                        </div>

                        {loading && (
                            <p className="text-muted-foreground">Memeriksa…</p>
                        )}
                        {problem && <InputError message={problem} />}

                        {preview && !loading && (
                            <div className="space-y-2 rounded-lg border p-3">
                                <p>
                                    Akan pindah: {preview.buildings} gedung,{' '}
                                    {preview.rooms} kamar, {preview.residents}{' '}
                                    penghuni aktif
                                    {preview.kiosks > 0 &&
                                        `, ${preview.kiosks} kios presensi`}
                                    .
                                </p>
                                {preview.review > 0 && (
                                    <p className="text-amber-700 dark:text-amber-400">
                                        {preview.review} santri tidak terdaftar
                                        di lembaga di bawah {targetLabel} dan
                                        akan bertanda Perlu ditinjau.
                                    </p>
                                )}
                                {preview.types_matched + preview.types_created >
                                    0 && (
                                    <p className="text-muted-foreground">
                                        Jenis pelanggaran:{' '}
                                        {preview.types_matched} dicocokkan
                                        dengan katalog {targetLabel},{' '}
                                        {preview.types_created} dibuat baru
                                        (nonaktif).
                                    </p>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    Tagihan biaya asrama yang sudah terbit tetap
                                    di lembaga lama; bulan berikutnya mengikuti
                                    jenis biaya {targetLabel}.
                                </p>
                                {preview.blockers.length > 0 && (
                                    <div className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-red-50 p-2 text-red-900 dark:bg-red-950 dark:text-red-100">
                                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                                        <div>
                                            Selesaikan dulu:
                                            <ul className="list-disc pl-4">
                                                {preview.blockers.map(
                                                    (blocker) => (
                                                        <li key={blocker}>
                                                            {blocker}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="move-reason">Alasan</Label>
                            <textarea
                                id="move-reason"
                                name="reason"
                                rows={3}
                                minLength={5}
                                maxLength={move.reasonMax}
                                className={textareaClass}
                                placeholder="Mis. reorganisasi unit, asrama diserahkan ke Unit 2"
                                required
                            />
                            <InputError message={errors.reason} />
                        </div>

                        <InputError message={errors.form} />
                        <Button
                            type="submit"
                            disabled={processing || blocked || loading}
                        >
                            {processing ? 'Memindahkan…' : 'Pindahkan'}
                        </Button>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}
