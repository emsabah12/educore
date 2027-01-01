import { Form, Head, Link } from '@inertiajs/react';
import { CalendarPlus, ChevronRight } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import {
    ErrorBox,
    PeriodBadge,
    SchedulePeriodForm,
    type PeriodState,
} from '@/components/academic/schedule-period-form';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { dateRange } from '@/lib/date-range';

type Period = {
    id: string;
    name: string;
    organization: string;
    start: string;
    end: string;
    status: 'DRAF' | 'AKTIF';
    state: PeriodState;
    state_label: string;
    entries: number;
};

type Props = {
    organizations: { value: string; label: string }[];
    periods: Period[];
    nameMax: number;
    today: string;
};

const BASE_URL = '/akademik/jadwal-khusus';

/**
 * Daftar periode jadwal khusus (PRD-002 §27.2, AC-14c-1b). Draf dari beberapa lembaga bisa diaktifkan
 * bersamaan, supaya guru lintas lembaga tidak dianggap bentrok dengan jadwal lama lembaga yang belum aktif.
 */
export default function SchedulePeriods({
    organizations,
    periods,
    nameMax,
    today,
}: Props) {
    const [adding, setAdding] = useState(false);
    const [selected, setSelected] = useState<string[]>([]);
    const [confirming, setConfirming] = useState(false);
    const ready = periods.filter(
        (period) =>
            period.status === 'DRAF' &&
            period.entries > 0 &&
            period.end >= today,
    );
    const chosen = ready.filter((period) => selected.includes(period.id));

    const toggle = (id: string) =>
        setSelected((current) =>
            current.includes(id)
                ? current.filter((item) => item !== id)
                : [...current, id],
        );

    return (
        <>
            <Head title="Jadwal khusus" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Jadwal khusus"
                        description="Jadwal pengganti untuk rentang tanggal tertentu, mis. Ramadan. Jadwal reguler tidak diubah dan berlaku lagi otomatis sesudah tanggal selesai."
                    />
                    {organizations.length > 0 && (
                        <Button type="button" onClick={() => setAdding(true)}>
                            <CalendarPlus />
                            Buat periode
                        </Button>
                    )}
                </div>

                {organizations.length === 0 ? (
                    <Empty>
                        Belum ada lembaga yang jadwalnya bisa Anda kelola dari
                        lembaga kerja ini.
                    </Empty>
                ) : periods.length === 0 ? (
                    <Empty>
                        Belum ada periode jadwal khusus. Buat periode, salin
                        jadwal reguler dengan jam baru, lalu aktifkan.
                    </Empty>
                ) : (
                    <ul className="grid gap-3">
                        {periods.map((period) => {
                            const selectable = ready.includes(period);

                            return (
                                <li
                                    key={period.id}
                                    className="flex items-center gap-3 rounded-xl border p-4"
                                >
                                    {ready.length > 1 && (
                                        <input
                                            type="checkbox"
                                            className="size-5 shrink-0 accent-primary disabled:opacity-30"
                                            aria-label={`Pilih ${period.name} ${period.organization}`}
                                            disabled={!selectable}
                                            checked={
                                                selectable &&
                                                selected.includes(period.id)
                                            }
                                            onChange={() => toggle(period.id)}
                                        />
                                    )}
                                    <Link
                                        href={`${BASE_URL}/${period.id}`}
                                        className="flex min-w-0 flex-1 items-center justify-between gap-3"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium">
                                                    {period.name}
                                                </span>
                                                <PeriodBadge
                                                    state={period.state}
                                                    label={period.state_label}
                                                />
                                            </div>
                                            <p className="text-sm text-muted-foreground">
                                                {period.organization} ·{' '}
                                                {dateRange(
                                                    period.start,
                                                    period.end,
                                                )}{' '}
                                                ·{' '}
                                                {period.entries === 0
                                                    ? 'belum ada jadwal'
                                                    : `${period.entries} jadwal`}
                                            </p>
                                        </div>
                                        <ChevronRight className="size-5 shrink-0 text-muted-foreground" />
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                )}

                {chosen.length > 0 && (
                    <div className="sticky bottom-20 flex flex-col gap-2 rounded-xl border bg-card p-4 shadow-lg sm:flex-row sm:items-center sm:justify-between md:bottom-4">
                        <p className="text-sm">{chosen.length} draf dipilih</p>
                        <Button
                            type="button"
                            onClick={() => setConfirming(true)}
                        >
                            Aktifkan bersamaan
                        </Button>
                    </div>
                )}
            </div>

            <FormDialog
                open={adding}
                onOpenChange={setAdding}
                title="Buat periode jadwal khusus"
                description="Dibuat sebagai draf. Belum memengaruhi presensi atau jadwal siapa pun sampai diaktifkan."
            >
                <SchedulePeriodForm
                    action={BASE_URL}
                    method="post"
                    organizations={organizations}
                    nameMax={nameMax}
                    today={today}
                    onDone={() => setAdding(false)}
                />
            </FormDialog>

            <FormDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={`Aktifkan ${chosen.length} periode?`}
                description="Bentrok guru diperiksa untuk semuanya. Bila ada satu saja, tidak ada yang diaktifkan."
            >
                <Form
                    action={`${BASE_URL}/aktifkan`}
                    method="post"
                    errorBag="activate"
                    options={{ preserveScroll: true }}
                    onSuccess={() => {
                        setConfirming(false);
                        setSelected([]);
                    }}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <ul className="list-inside list-disc text-sm">
                                {chosen.map((period) => (
                                    <li key={period.id}>
                                        {period.name} — {period.organization} (
                                        {dateRange(period.start, period.end)})
                                        <input
                                            type="hidden"
                                            name="period_ids[]"
                                            value={period.id}
                                        />
                                    </li>
                                ))}
                            </ul>
                            <ErrorBox
                                message={errors.period_ids ?? errors.form}
                            />
                            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setConfirming(false)}
                                >
                                    Batal
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Memeriksa…' : 'Aktifkan'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>
        </>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}
