import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

export type PeriodState = 'draf' | 'akan' | 'berjalan' | 'selesai';

const STATE_CLASS: Record<PeriodState, string> = {
    draf: 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-100',
    akan: 'bg-sky-100 text-sky-900 dark:bg-sky-950/60 dark:text-sky-100',
    berjalan:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100',
    selesai: 'bg-muted text-muted-foreground',
};

export function PeriodBadge({
    state,
    label,
}: {
    state: PeriodState;
    label: string;
}) {
    return (
        <Badge variant="secondary" className={STATE_CLASS[state]}>
            {label}
        </Badge>
    );
}

/** Pesan galat yang bisa berisi beberapa baris (daftar bentrok). */
export function ErrorBox({
    message,
    className,
}: {
    message?: string;
    className?: string;
}) {
    if (!message) {
        return null;
    }

    return (
        <p
            role="alert"
            className={cn(
                'rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm whitespace-pre-line text-destructive',
                className,
            )}
        >
            {message}
        </p>
    );
}

/**
 * Isian periode jadwal khusus (AC-14c-1b): tambah (pilih lembaga) atau ubah. Saat periode aktif, tanggal mulai
 * dikunci. Semua aturan dicek server.
 */
export function SchedulePeriodForm({
    action,
    method,
    organizations,
    initial,
    lockStart = false,
    nameMax,
    today,
    onDone,
}: {
    action: string;
    method: 'post' | 'patch';
    organizations?: Option[];
    initial?: { name: string; start: string; end: string };
    lockStart?: boolean;
    nameMax: number;
    today: string;
    onDone: () => void;
}) {
    return (
        <Form
            action={action}
            method={method}
            errorBag="period"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    {organizations && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="p-org">Lembaga</Label>
                            <select
                                id="p-org"
                                name="organization_id"
                                className={selectClass}
                                required
                                defaultValue={
                                    organizations.length === 1
                                        ? organizations[0].value
                                        : ''
                                }
                            >
                                <option value="" disabled>
                                    Pilih lembaga
                                </option>
                                {organizations.map((option) => (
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
                    )}
                    <div className="grid gap-1.5">
                        <Label htmlFor="p-name">Nama periode</Label>
                        <Input
                            id="p-name"
                            name="name"
                            required
                            maxLength={nameMax}
                            placeholder="mis. Ramadan 1448"
                            defaultValue={initial?.name}
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="p-start">Tanggal mulai</Label>
                            <Input
                                id="p-start"
                                type="date"
                                name="start_date"
                                required
                                readOnly={lockStart}
                                className={
                                    lockStart ? 'bg-muted opacity-70' : ''
                                }
                                defaultValue={initial?.start}
                            />
                            <InputError message={errors.start_date} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="p-end">Tanggal selesai</Label>
                            <Input
                                id="p-end"
                                type="date"
                                name="end_date"
                                required
                                min={today}
                                defaultValue={initial?.end}
                            />
                            <p className="text-xs text-muted-foreground">
                                Hari terakhir jadwal khusus dipakai.
                            </p>
                        </div>
                    </div>
                    <ErrorBox message={errors.end_date ?? errors.form} />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onDone}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
