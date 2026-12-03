import { Form } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { textareaClass } from '@/components/dormitory/mutation-forms';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * Pelanggaran & poin asrama (PRD-010 DM-11): pop-up Catat pelanggaran, tombol Batalkan, dan tanda poin/sanksi.
 * Dipakai halaman Pelanggaran dan Kamar saya.
 */

export type ViolationType = {
    id: string;
    name: string;
    category: string;
    category_label: string;
    points: number;
    is_active: boolean;
    used: boolean;
};

export type SanctionLevel = { id: string; min_points: number; name: string };

export type ViolationOptions = {
    categories: { value: string; label: string }[];
    noteMax: number;
    nameMax: number;
    levelNameMax: number;
    maxLevels: number;
    backdateDays: number;
    /** Hari ini menurut zona waktu yayasan (YYYY-MM-DD). */
    today: string;
};

export type ViolationRecord = {
    id: string;
    name: string;
    dormitory: string;
    room: string;
    type_name: string;
    category_label: string;
    points: number;
    occurred_on: string;
    academic_year_name: string;
    note: string | null;
    recorded_by_name: string | null;
    cancelled: boolean;
    cancelled_by_name: string | null;
    cancel_reason: string | null;
    can_cancel?: boolean;
};

type Candidate = {
    placement_id: string;
    organization_id: string;
    name: string;
    room: string;
    dormitory?: string;
};

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

/** "2026-12-03" → "3 Des 2026" (tanggal tanpa zona waktu). */
export const violationDate = (value: string): string => {
    const [year, month, day] = value.split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
};

const shiftDays = (date: string, days: number): string => {
    const [year, month, day] = date.split('-').map(Number);
    const shifted = new Date(Date.UTC(year, month - 1, day - days));

    return shifted.toISOString().slice(0, 10);
};

/** "12 poin" + tanda sanksi bila ada. */
export function PointsBadge({
    points,
    sanction,
}: {
    points: number;
    sanction: string | null;
}) {
    if (points === 0 && sanction === null) {
        return null;
    }

    return (
        <span className="inline-flex flex-wrap items-center gap-1.5">
            <Badge variant="outline">{points} poin</Badge>
            {sanction && (
                <Badge className="bg-destructive text-white">
                    <ShieldAlert className="size-3" />
                    {sanction}
                </Badge>
            )}
        </span>
    );
}

export function ViolationSummary({ row }: { row: ViolationRecord }) {
    return (
        <div className="space-y-1 text-sm">
            <p className="flex flex-wrap items-center gap-1.5">
                <span
                    className={
                        row.cancelled
                            ? 'font-medium text-muted-foreground line-through'
                            : 'font-medium'
                    }
                >
                    {row.type_name}
                </span>
                <Badge variant="outline">{row.category_label}</Badge>
                <Badge variant={row.cancelled ? 'outline' : 'secondary'}>
                    {row.points} poin
                </Badge>
                {row.cancelled && <Badge variant="outline">Dibatalkan</Badge>}
            </p>
            <p className="text-xs text-muted-foreground">
                {violationDate(row.occurred_on)} · TA {row.academic_year_name}
                {row.recorded_by_name && ` · dicatat ${row.recorded_by_name}`}
            </p>
            {row.note && (
                <p className="text-xs text-muted-foreground">
                    Kronologi: {row.note}
                </p>
            )}
            {row.cancelled && (
                <p className="text-xs text-muted-foreground">
                    Dibatalkan{' '}
                    {row.cancelled_by_name && `oleh ${row.cancelled_by_name}`}
                    {row.cancel_reason && `: ${row.cancel_reason}`}
                </p>
            )}
        </div>
    );
}

export function ViolationCancelButton({ row }: { row: ViolationRecord }) {
    return (
        <ConfirmAction
            trigger={
                <Button type="button" size="sm" variant="outline">
                    Batalkan
                </Button>
            }
            title={`Batalkan catatan pelanggaran ${row.name}?`}
            description={`${row.type_name} (${row.points} poin), ${violationDate(row.occurred_on)}. Catatan tetap tersimpan di riwayat tetapi poinnya tidak dihitung.`}
            action={`/asrama/pelanggaran/${row.id}/batalkan`}
            confirmLabel="Batalkan catatan"
            destructive
            reason={{
                name: 'reason',
                label: 'Alasan pembatalan',
                max: 300,
                placeholder: 'mis. Salah santri',
            }}
            errorBag={`violation-cancel-${row.id}`}
        />
    );
}

export function ViolationRecordDialog({
    open,
    onOpenChange,
    options,
    catalogs,
    preset,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    options: ViolationOptions;
    /** lembaga pemilik asrama → jenis pelanggaran aktif */
    catalogs: Record<string, ViolationType[]>;
    /** Santri sudah dipilih (Kamar saya). */
    preset?: Candidate;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Candidate[]>([]);
    const [picked, setPicked] = useState<Candidate | null>(null);

    useEffect(() => {
        if (preset || query.trim().length < 2) {
            setResults([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(
                `/asrama/pelanggaran/calon?q=${encodeURIComponent(query.trim())}`,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
                .then((response) => (response.ok ? response.json() : []))
                .then((data: Candidate[]) => setResults(data))
                .catch(() => undefined);
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [query, preset]);

    const selected = preset ?? picked;
    const types = selected ? (catalogs[selected.organization_id] ?? []) : [];

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Catat pelanggaran"
            description="Poin diambil dari katalog jenis pelanggaran dan langsung dihitung ke total tahun ajaran."
        >
            <Form
                action="/asrama/pelanggaran"
                method="post"
                errorBag="violation-new"
                resetOnSuccess
                onSuccess={() => {
                    setPicked(null);
                    setQuery('');
                    onOpenChange(false);
                }}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <input
                            type="hidden"
                            name="placement_id"
                            value={selected?.placement_id ?? ''}
                        />
                        {selected ? (
                            <div className="flex items-center justify-between gap-2 rounded-lg border p-3 text-sm">
                                <span>
                                    <span className="font-medium">
                                        {selected.name}
                                    </span>{' '}
                                    · kamar {selected.room}
                                </span>
                                {!preset && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => setPicked(null)}
                                    >
                                        Ganti
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="violation-search">Santri</Label>
                                <Input
                                    id="violation-search"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="Ketik minimal 2 huruf nama"
                                    autoComplete="off"
                                    autoFocus
                                />
                                {query.trim().length >= 2 &&
                                    results.length === 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            Belum ada santri yang cocok.
                                        </p>
                                    )}
                                {results.length > 0 && (
                                    <ul className="max-h-56 divide-y overflow-y-auto rounded-lg border">
                                        {results.map((candidate) => (
                                            <li key={candidate.placement_id}>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setPicked(candidate)
                                                    }
                                                    className="w-full px-3 py-2 text-left text-sm hover:bg-muted"
                                                >
                                                    <span className="font-medium">
                                                        {candidate.name}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {candidate.dormitory} ·
                                                        kamar {candidate.room}
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <InputError message={errors.placement_id} />
                            </div>
                        )}

                        {selected && types.length === 0 && (
                            <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                                Katalog jenis pelanggaran lembaga asrama ini
                                masih kosong. Minta pengurus mengisinya di
                                Pelanggaran → Pengaturan.
                            </p>
                        )}

                        {selected && types.length > 0 && (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="violation-type">
                                        Jenis pelanggaran
                                    </Label>
                                    <select
                                        id="violation-type"
                                        name="type_id"
                                        className={selectClass}
                                        required
                                        defaultValue=""
                                    >
                                        <option value="" disabled>
                                            Pilih jenis
                                        </option>
                                        {options.categories.map((category) => (
                                            <optgroup
                                                key={category.value}
                                                label={category.label}
                                            >
                                                {types
                                                    .filter(
                                                        (type) =>
                                                            type.category ===
                                                            category.value,
                                                    )
                                                    .map((type) => (
                                                        <option
                                                            key={type.id}
                                                            value={type.id}
                                                        >
                                                            {type.name} (
                                                            {type.points} poin)
                                                        </option>
                                                    ))}
                                            </optgroup>
                                        ))}
                                    </select>
                                    <InputError message={errors.type_id} />
                                </div>
                                <div className="grid gap-2 sm:max-w-48">
                                    <Label htmlFor="violation-date">
                                        Tanggal kejadian
                                    </Label>
                                    <Input
                                        id="violation-date"
                                        name="date"
                                        type="date"
                                        defaultValue={options.today}
                                        max={options.today}
                                        min={shiftDays(
                                            options.today,
                                            options.backdateDays,
                                        )}
                                        required
                                    />
                                    <InputError message={errors.date} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="violation-note">
                                        Kronologi (opsional)
                                    </Label>
                                    <textarea
                                        id="violation-note"
                                        name="note"
                                        rows={3}
                                        maxLength={options.noteMax}
                                        className={textareaClass}
                                        placeholder="Singkat: apa yang terjadi, di mana"
                                    />
                                    <InputError message={errors.note} />
                                </div>
                            </>
                        )}

                        <InputError message={errors.form} />
                        <Button
                            type="submit"
                            disabled={
                                processing || !selected || types.length === 0
                            }
                        >
                            {processing ? 'Menyimpan…' : 'Catat pelanggaran'}
                        </Button>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}
