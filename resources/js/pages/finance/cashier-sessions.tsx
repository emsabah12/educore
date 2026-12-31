import { Form, Head, Link, router } from '@inertiajs/react';
import { CircleAlert, DoorOpen } from 'lucide-react';
import { useState } from 'react';
import {
    differenceText,
    formatDay,
    formatRupiah,
    SessionBadge,
} from '@/components/finance/cashier-session-parts';
import type { SessionRow } from '@/components/finance/cashier-session-parts';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Desk = {
    value: string;
    label: string;
    required: boolean;
    /** Sesi saya yang belum ditutup di lembaga ini. */
    session_id: string | null;
};

type Option = { value: string; label: string };

type Filters = {
    date: string | null;
    cashier: string | null;
    status: string | null;
};

type Props = {
    filters: Filters;
    options: { cashiers: Option[]; statuses: Option[] };
    /** Sesi saya yang dikembalikan bendahara untuk dihitung ulang. */
    returned: { id: string; date: string; organization: string }[];
    desks: Desk[];
    canVerify: boolean;
    /** Lembaga yang langsung dibukakan formnya (dari halaman Kasir). */
    openFor: string | null;
    sessions: {
        rows: SessionRow[];
        total: number;
        page: number;
        last_page: number;
    };
};

/** Keuangan → Sesi kasir (PRD-017 §9): buka sesi, sesi berjalan, dan riwayat dengan saringan bagi pemeriksa. */
export default function CashierSessions({
    filters,
    options,
    returned,
    desks,
    canVerify,
    openFor,
    sessions,
}: Props) {
    const [opening, setOpening] = useState(openFor !== null);
    const available = desks.filter((desk) => desk.session_id === null);
    const active = desks.filter((desk) => desk.session_id !== null);
    const filtered = Object.values(filters).some((value) => value !== null);
    const visit = (next: Filters, halaman = 1) =>
        router.get(
            '/keuangan/sesi-kasir',
            {
                ...(next.date ? { tanggal: next.date } : {}),
                ...(next.cashier ? { kasir: next.cashier } : {}),
                ...(next.status ? { status: next.status } : {}),
                ...(halaman > 1 ? { halaman } : {}),
            },
            { preserveScroll: true, preserveState: true },
        );
    const open = (halaman: number) => visit(filters, halaman);

    return (
        <>
            <Head title="Sesi kasir" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading
                        title="Sesi kasir"
                        description="Catat saldo awal, terima dan keluarkan uang tunai, lalu hitung isi laci sebelum pulang."
                    />
                    {available.length > 0 && (
                        <Button type="button" onClick={() => setOpening(true)}>
                            <DoorOpen />
                            Buka sesi
                        </Button>
                    )}
                </div>

                {returned.length > 0 && (
                    <ul
                        aria-label="Sesi yang harus dihitung ulang"
                        className="space-y-2"
                    >
                        {returned.map((session) => (
                            <li
                                key={session.id}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                            >
                                <span className="flex min-w-0 gap-2">
                                    <CircleAlert className="mt-0.5 size-4 shrink-0" />
                                    <span className="break-words">
                                        {`Sesi ${formatDay(session.date)} di ${session.organization} dikembalikan bendahara.`}
                                    </span>
                                </span>
                                <Button asChild size="sm">
                                    <Link
                                        href={`/keuangan/sesi-kasir/${session.id}`}
                                    >
                                        Hitung ulang
                                    </Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}

                {active.length > 0 && (
                    <section
                        aria-labelledby="active-title"
                        className="space-y-3"
                    >
                        <h2 id="active-title" className="font-medium">
                            Sesi Anda yang berjalan
                        </h2>
                        <ul className="divide-y rounded-xl border">
                            {active.map((desk) => (
                                <li
                                    key={desk.value}
                                    className="flex flex-wrap items-center justify-between gap-2 p-4"
                                >
                                    <span className="font-medium break-words">
                                        {desk.label}
                                    </span>
                                    <Button asChild size="sm">
                                        <Link
                                            href={`/keuangan/sesi-kasir/${desk.session_id}`}
                                        >
                                            Lihat sesi
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-labelledby="history-title" className="space-y-3">
                    <h2 id="history-title" className="font-medium">
                        {canVerify ? 'Semua sesi' : 'Riwayat sesi Anda'}
                    </h2>
                    {canVerify && (sessions.total > 0 || filtered) && (
                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-date">Tanggal</Label>
                                <Input
                                    id="filter-date"
                                    type="date"
                                    value={filters.date ?? ''}
                                    onChange={(event) =>
                                        visit({
                                            ...filters,
                                            date: event.target.value || null,
                                        })
                                    }
                                />
                            </div>
                            <FilterSelect
                                id="filter-cashier"
                                label="Kasir"
                                all="Semua kasir"
                                value={filters.cashier}
                                options={options.cashiers}
                                onChange={(cashier) =>
                                    visit({ ...filters, cashier })
                                }
                            />
                            <FilterSelect
                                id="filter-status"
                                label="Status"
                                all="Semua status"
                                value={filters.status}
                                options={options.statuses}
                                onChange={(status) =>
                                    visit({ ...filters, status })
                                }
                            />
                        </div>
                    )}
                    {sessions.rows.length === 0 && filtered ? (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                            Tidak ada sesi yang sesuai saringan.
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    visit({
                                        date: null,
                                        cashier: null,
                                        status: null,
                                    })
                                }
                            >
                                Hapus saringan
                            </Button>
                        </div>
                    ) : sessions.rows.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                            {available.length > 0
                                ? 'Belum ada sesi. Tekan Buka sesi untuk mulai menerima uang tunai.'
                                : 'Belum ada sesi kasir.'}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {sessions.rows.map((session) => (
                                <SessionItem
                                    key={session.id}
                                    session={session}
                                />
                            ))}
                        </ul>
                    )}
                    {sessions.last_page > 1 && (
                        <nav
                            aria-label="Halaman sesi kasir"
                            className="flex items-center justify-between gap-2"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={sessions.page <= 1}
                                onClick={() => open(sessions.page - 1)}
                            >
                                Sebelumnya
                            </Button>
                            <span className="text-sm text-muted-foreground">
                                {`Halaman ${sessions.page} dari ${sessions.last_page}`}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={sessions.page >= sessions.last_page}
                                onClick={() => open(sessions.page + 1)}
                            >
                                Berikutnya
                            </Button>
                        </nav>
                    )}
                </section>
            </div>

            <FormDialog
                open={opening}
                onOpenChange={setOpening}
                title="Buka sesi kasir"
                description="Hitung uang yang Anda terima dari bendahara untuk kembalian, lalu isi jumlahnya."
            >
                <Form
                    action="/keuangan/sesi-kasir"
                    method="post"
                    errorBag="openSession"
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {available.length > 1 ? (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="session-organization">
                                        Lembaga
                                    </Label>
                                    <select
                                        id="session-organization"
                                        name="organization_id"
                                        className={selectClass}
                                        defaultValue={openFor ?? ''}
                                        required
                                    >
                                        <option value="" disabled>
                                            Pilih lembaga
                                        </option>
                                        {available.map((desk) => (
                                            <option
                                                key={desk.value}
                                                value={desk.value}
                                            >
                                                {desk.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={errors.organization_id}
                                    />
                                </div>
                            ) : (
                                <>
                                    <input
                                        type="hidden"
                                        name="organization_id"
                                        value={available[0]?.value ?? ''}
                                    />
                                    <p className="text-sm font-medium">
                                        {available[0]?.label}
                                    </p>
                                </>
                            )}
                            <div className="grid gap-1.5">
                                <Label htmlFor="session-opening">
                                    Saldo awal (Rp)
                                </Label>
                                <Input
                                    id="session-opening"
                                    name="opening_amount"
                                    inputMode="numeric"
                                    placeholder="mis. 1.000.000"
                                    maxLength={20}
                                    autoFocus
                                    required
                                />
                                <p className="text-xs text-muted-foreground">
                                    Tulis 0 bila laci kosong.
                                </p>
                                <InputError message={errors.opening_amount} />
                            </div>
                            <InputError message={errors.form} />
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Membuka…' : 'Buka sesi'}
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>
        </>
    );
}

function SessionItem({ session }: { session: SessionRow }) {
    const difference = session.final_difference ?? session.difference;

    return (
        <li className="flex flex-col gap-2 p-4 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0 space-y-1">
                <Link
                    href={`/keuangan/sesi-kasir/${session.id}`}
                    className="font-medium text-primary hover:underline"
                >
                    {formatDay(session.date)}
                </Link>
                <p className="text-sm break-words text-muted-foreground">
                    {`${session.cashier} · ${session.organization}`}
                </p>
                <SessionBadge session={session} />
            </div>
            <div className="text-sm sm:text-right">
                {session.counted_amount !== null && difference !== null ? (
                    <>
                        <p className="font-semibold tabular-nums">
                            {formatRupiah(session.counted_amount)}
                        </p>
                        <p
                            className={
                                difference === 0
                                    ? 'text-muted-foreground'
                                    : 'font-medium text-destructive'
                            }
                        >
                            {differenceText(difference)}
                        </p>
                    </>
                ) : (
                    <p className="text-muted-foreground">
                        {`Saldo awal ${formatRupiah(session.opening_amount)}`}
                    </p>
                )}
            </div>
        </li>
    );
}

function FilterSelect({
    id,
    label,
    all,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    all: string;
    value: string | null;
    options: Option[];
    onChange: (value: string | null) => void;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value || null)}
            >
                <option value="">{all}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}
