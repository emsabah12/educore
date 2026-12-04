import { Form, Head, router } from '@inertiajs/react';
import { Pencil, Smartphone, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Problem = {
    id: string;
    at: string;
    name: string | null;
    phone: string;
    kind: string;
    status: 'GAGAL' | 'BATAS';
    error: string | null;
    fallback_reason: string | null;
    can_resend: boolean;
};

type WebSession = {
    session: string;
    dailyLimit: number;
    dailyUsed: number;
};

type Props = {
    month: string;
    months: { value: string; label: string }[];
    isCurrent: boolean;
    configured: boolean;
    web: WebSession | null;
    dailyDefault: number;
    dailyMax: number;
    channels: { WAWEB: number; KAPSO: number };
    diverted: number;
    limit: number | null;
    limitMax: number;
    used: number;
    billed: number;
    price: number;
    cost: number;
    statuses: Record<string, number>;
    byKind: { label: string; total: number }[];
    problems: Problem[];
};

const STATUS_LABELS: Record<string, string> = {
    ANTRE: 'Antre',
    TERKIRIM: 'Terkirim',
    DITERIMA: 'Diterima',
    DIBACA: 'Dibaca',
    GAGAL: 'Gagal',
    BATAS: 'Terkena batas',
    NONAKTIF: 'Nonaktif (kunci kosong)',
};

const SESSION_LABELS: Record<string, string> = {
    WORKING: 'Tersambung',
    SCAN_QR_CODE: 'Perlu scan QR ulang',
    STARTING: 'Sedang menyala',
    STOPPED: 'Berhenti',
    FAILED: 'Gagal',
    TIDAK_TERJANGKAU: 'Server WAHA tidak terjangkau',
};

const number = new Intl.NumberFormat('id-ID');
const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});
const stamp = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

/**
 * Pengaturan → Pemantauan WhatsApp (PRD-010 DM-16b, DM-17): pemakaian vs batas bulanan (semua saluran), sesi & batas
 * harian WA Web, perkiraan biaya (hanya Kapso), rincian status, saluran & jenis, pesan gagal/terkena batas dengan
 * Kirim ulang. Hanya Admin Yayasan.
 */
export default function WhatsAppMonitor(props: Props) {
    const [editing, setEditing] = useState(false);
    const [editingDaily, setEditingDaily] = useState(false);
    const web = props.web;
    const sessionOk = web?.session === 'WORKING';
    const percent =
        props.limit === null
            ? null
            : Math.min(100, Math.floor((props.used * 100) / props.limit));

    return (
        <>
            <Head title="Pemantauan WhatsApp" />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Pemantauan WhatsApp"
                        description="Pemakaian pesan notifikasi WhatsApp, batas bulanan, dan pesan yang gagal."
                    />
                    <select
                        aria-label="Bulan"
                        className={`${selectClass} sm:w-48`}
                        value={props.month}
                        onChange={(event) =>
                            router.get(
                                '/pemantauan-whatsapp',
                                { bulan: event.target.value },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {props.months.map((month) => (
                            <option key={month.value} value={month.value}>
                                {month.label}
                            </option>
                        ))}
                    </select>
                </div>

                {web === null && !props.configured && (
                    <p className="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                        WhatsApp belum aktif: WA Web (WAHA) dan Kapso di .env
                        server masih kosong. Pesan dicatat Nonaktif dan tidak
                        dikirim.
                    </p>
                )}
                {web !== null && !props.configured && (
                    <p className="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                        Cadangan Kapso belum diatur: bila WA Web gagal, pesan
                        dicatat Gagal.
                    </p>
                )}

                {web !== null && (
                    <section className="flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-start gap-3">
                            <Smartphone className="mt-0.5 size-5 shrink-0 text-primary" />
                            <div className="space-y-1">
                                <p className="flex flex-wrap items-center gap-2 font-medium">
                                    WA Web (WAHA)
                                    <Badge
                                        variant={
                                            sessionOk
                                                ? 'secondary'
                                                : 'destructive'
                                        }
                                    >
                                        {SESSION_LABELS[web.session] ??
                                            web.session}
                                    </Badge>
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    Hari ini {number.format(web.dailyUsed)} dari{' '}
                                    {number.format(web.dailyLimit)} pesan.{' '}
                                    {sessionOk
                                        ? 'Lewat batas harian, pesan dikirim lewat Kapso.'
                                        : 'Pesan sementara dikirim lewat Kapso. Periksa sesi di dashboard WAHA.'}
                                </p>
                            </div>
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            className="self-start sm:self-center"
                            onClick={() => setEditingDaily(true)}
                        >
                            <Pencil />
                            Batas harian
                        </Button>
                    </section>
                )}

                <div className="grid gap-3 sm:grid-cols-3">
                    <section className="space-y-2 rounded-xl border p-4">
                        <div className="flex items-start justify-between gap-2">
                            <p className="text-sm text-muted-foreground">
                                Terpakai{props.isCurrent ? ' bulan ini' : ''}
                            </p>
                            {props.isCurrent && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil />
                                    Batas
                                </Button>
                            )}
                        </div>
                        <p className="text-2xl font-semibold">
                            {number.format(props.used)}
                            <span className="text-base font-normal text-muted-foreground">
                                {props.limit === null
                                    ? ' · tanpa batas'
                                    : ` / ${number.format(props.limit)}`}
                            </span>
                        </p>
                        {percent !== null && (
                            <div
                                className="h-2 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-valuenow={percent}
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-label="Pemakaian terhadap batas"
                            >
                                <div
                                    className={
                                        percent >= 100
                                            ? 'h-full bg-destructive'
                                            : percent >= 80
                                              ? 'h-full bg-amber-500'
                                              : 'h-full bg-primary'
                                    }
                                    style={{ width: `${percent}%` }}
                                />
                            </div>
                        )}
                    </section>
                    <section className="space-y-1 rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            Perkiraan biaya Meta
                        </p>
                        <p className="text-2xl font-semibold">
                            {rupiah.format(props.cost)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {number.format(props.billed)} pesan Kapso ×{' '}
                            {rupiah.format(props.price)}. WA Web tidak ditagih.
                            Perkiraan; tagihan resmi dari Meta.
                        </p>
                    </section>
                    <section className="space-y-1 rounded-xl border p-4">
                        <p className="text-sm text-muted-foreground">
                            Gagal / terkena batas
                        </p>
                        <p className="text-2xl font-semibold">
                            {number.format(
                                (props.statuses.GAGAL ?? 0) +
                                    (props.statuses.BATAS ?? 0),
                            )}
                        </p>
                    </section>
                </div>

                <div className="grid gap-3 md:grid-cols-3">
                    <section className="rounded-xl border p-4 text-sm">
                        <h2 className="mb-2 font-medium">
                            Terkirim menurut saluran
                        </h2>
                        <dl className="divide-y">
                            {(
                                [
                                    ['WA Web', props.channels.WAWEB],
                                    ['Kapso', props.channels.KAPSO],
                                    ['Dialihkan ke Kapso', props.diverted],
                                ] as const
                            ).map(([label, total]) => (
                                <div
                                    key={label}
                                    className="flex justify-between py-1.5"
                                >
                                    <dt className="text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="font-medium">
                                        {number.format(total)}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                    <section className="rounded-xl border p-4 text-sm">
                        <h2 className="mb-2 font-medium">Menurut status</h2>
                        <dl className="divide-y">
                            {Object.entries(STATUS_LABELS).map(
                                ([key, label]) => (
                                    <div
                                        key={key}
                                        className="flex justify-between py-1.5"
                                    >
                                        <dt className="text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="font-medium">
                                            {number.format(
                                                props.statuses[key] ?? 0,
                                            )}
                                        </dd>
                                    </div>
                                ),
                            )}
                        </dl>
                    </section>
                    <section className="rounded-xl border p-4 text-sm">
                        <h2 className="mb-2 font-medium">
                            Pesan terkirim menurut jenis
                        </h2>
                        {props.byKind.length === 0 ? (
                            <p className="text-muted-foreground">
                                Belum ada pesan terkirim.
                            </p>
                        ) : (
                            <dl className="divide-y">
                                {props.byKind.map((row) => (
                                    <div
                                        key={row.label}
                                        className="flex justify-between gap-3 py-1.5"
                                    >
                                        <dt className="text-muted-foreground">
                                            {row.label}
                                        </dt>
                                        <dd className="font-medium">
                                            {number.format(row.total)}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </section>
                </div>

                <section className="space-y-2">
                    <h2 className="font-medium">Gagal & terkena batas</h2>
                    {props.problems.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                            Tidak ada pesan gagal di bulan ini.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {props.problems.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex flex-col gap-2 p-3 text-sm sm:flex-row sm:items-start sm:justify-between"
                                >
                                    <div className="min-w-0 flex-1 space-y-0.5">
                                        <p className="font-medium">
                                            {row.name ?? 'Penerima'} ·{' '}
                                            <span className="font-mono">
                                                {row.phone}
                                            </span>
                                        </p>
                                        <p className="text-muted-foreground">
                                            {row.kind} ·{' '}
                                            {stamp.format(new Date(row.at))}
                                        </p>
                                        {row.error && (
                                            <p className="break-words text-destructive">
                                                {row.error}
                                            </p>
                                        )}
                                        {row.fallback_reason &&
                                            !row.error?.startsWith(
                                                row.fallback_reason,
                                            ) && (
                                                <p className="break-words text-muted-foreground">
                                                    Dialihkan dari WA Web:{' '}
                                                    {row.fallback_reason}
                                                </p>
                                            )}
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        <Badge
                                            variant={
                                                row.status === 'GAGAL'
                                                    ? 'destructive'
                                                    : 'secondary'
                                            }
                                        >
                                            {STATUS_LABELS[row.status]}
                                        </Badge>
                                        {row.can_resend && (
                                            <ConfirmAction
                                                trigger={
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        Kirim ulang
                                                    </Button>
                                                }
                                                title="Kirim ulang pesan ini?"
                                                description="Pesan masuk antrean lagi (WA Web dulu bila diatur, lalu Kapso) dan dihitung ke batas bulan ini."
                                                action={`/pemantauan-whatsapp/${row.id}/kirim-ulang`}
                                                confirmLabel="Kirim ulang"
                                                destructive={false}
                                                errorBag={`whatsapp-resend-${row.id}`}
                                            />
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <FormDialog
                open={editing}
                onOpenChange={setEditing}
                title="Batas pesan WhatsApp per bulan"
                description="Lewat batas, pesan WhatsApp tidak dikirim (email tetap). Kosongkan untuk tanpa batas."
            >
                <Form
                    action="/pemantauan-whatsapp/batas"
                    method="post"
                    errorBag="whatsapp-limit"
                    onSuccess={() => setEditing(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="whatsapp-limit">
                                    Batas (pesan per bulan)
                                </Label>
                                <Input
                                    id="whatsapp-limit"
                                    name="limit"
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={props.limitMax}
                                    defaultValue={props.limit ?? ''}
                                    placeholder="Tanpa batas"
                                />
                                <InputError message={errors.limit} />
                            </div>
                            <Button type="submit" disabled={processing}>
                                Simpan
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>

            <FormDialog
                open={editingDaily}
                onOpenChange={setEditingDaily}
                title="Batas harian WA Web"
                description={`Sesudah tercapai, pesan hari itu dikirim lewat Kapso. Bawaan ${number.format(props.dailyDefault)} pesan; makin kecil makin aman untuk nomor WA Web.`}
            >
                <Form
                    action="/pemantauan-whatsapp/batas-harian"
                    method="post"
                    onSuccess={() => setEditingDaily(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="whatsapp-daily-limit">
                                    Batas (pesan per hari)
                                </Label>
                                <Input
                                    id="whatsapp-daily-limit"
                                    name="daily_limit"
                                    type="number"
                                    inputMode="numeric"
                                    required
                                    min={1}
                                    max={props.dailyMax}
                                    defaultValue={
                                        web?.dailyLimit ?? props.dailyDefault
                                    }
                                />
                                <InputError message={errors.daily_limit} />
                            </div>
                            <Button type="submit" disabled={processing}>
                                Simpan
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>
        </>
    );
}
