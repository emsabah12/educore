import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    ChevronRight,
    TriangleAlert,
} from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import { AssetCode } from '@/components/inventory/asset';
import { formatDate } from '@/components/inventory/format';
import type { SheetItem } from '@/components/inventory/stocktake';
import {
    countText,
    Progress,
    StocktakeBadge,
} from '@/components/inventory/stocktake';
import { Button } from '@/components/ui/button';

type Room = {
    id: string;
    name: string;
    total: number;
    checked: number;
    missing: number;
    found_here: number;
    done: boolean;
    done_by: string | null;
    can_fill: boolean;
};

type Summary = {
    matched: number;
    condition: number;
    moved: number;
    missing: number;
    pending: number;
    changed: number;
    surplus: number;
    writeoff: string | null;
    warnings: string[];
};

type Detail = {
    id: string;
    number: string;
    title: string;
    organization: string;
    status: string;
    status_label: string;
    started_on: string;
    creator: string | null;
    closer: string | null;
    closed_at: string | null;
    cancel_reason: string | null;
    summary: Summary | null;
    writeoff_id: string | null;
    writeoff_number: string | null;
    rooms: Room[];
    review: {
        present: number;
        elsewhere: number;
        missing: number;
        pending: number;
        differs: number;
    } | null;
    findings: SheetItem[];
    items: number;
    checked: number;
    rooms_done: number;
};

/**
 * Detail sesi opname (PRD-013 §12.2, §12.4, IV-8a): progres per ruangan → lembar; petugas: Tutup & terapkan (dengan
 * tinjauan) / Batalkan. Sesudah ditutup: ringkasan, peringatan, daftar temuan, pengajuan Hilang.
 */
export default function StocktakeShow({
    stocktake,
    canManage,
}: {
    stocktake: Detail;
    canManage: boolean;
}) {
    const review = stocktake.review;
    const summary = stocktake.summary;

    return (
        <>
            <Head title={`Opname ${stocktake.number}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/opname"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke stok opname
                </Link>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                            <p className="font-mono text-sm text-muted-foreground">
                                {stocktake.number}
                            </p>
                            <h1 className="text-2xl font-semibold break-words">
                                {stocktake.title}
                            </h1>
                            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                <StocktakeBadge
                                    status={stocktake.status}
                                    label={stocktake.status_label}
                                />
                                <span className="break-words">
                                    {stocktake.organization} · mulai{' '}
                                    {formatDate(stocktake.started_on)}
                                    {stocktake.creator &&
                                        ` oleh ${stocktake.creator}`}
                                </span>
                            </div>
                        </div>
                        {canManage && review && (
                            <div className="flex flex-wrap gap-2">
                                <ConfirmAction
                                    trigger={
                                        <Button>Tutup &amp; terapkan</Button>
                                    }
                                    title="Tutup sesi & terapkan temuan?"
                                    description={`Ada ${review.present} · Kondisi/jumlah berbeda ${review.differs} · Di ruang lain ${review.elsewhere} (dipindah otomatis) · Tidak ada ${review.missing} (diajukan dihapus alasan Hilang) · Belum dicek ${review.pending} (tidak diubah). Barang yang berubah selama opname dilewati. Sesi tidak bisa dibuka lagi.`}
                                    action={`/sarpras/opname/${stocktake.id}/tutup`}
                                    confirmLabel="Tutup & terapkan"
                                    errorBag="close"
                                />
                                <ConfirmAction
                                    trigger={
                                        <Button variant="outline">
                                            Batalkan
                                        </Button>
                                    }
                                    title="Batalkan sesi opname?"
                                    description="Semua isian diabaikan; aset tidak berubah."
                                    action={`/sarpras/opname/${stocktake.id}/batalkan`}
                                    confirmLabel="Batalkan sesi"
                                    errorBag="cancel"
                                    reason={{
                                        label: 'Alasan pembatalan',
                                        max: 300,
                                        placeholder: 'Mis. salah pilih lembaga',
                                        required: true,
                                    }}
                                />
                            </div>
                        )}
                    </div>
                    <Progress
                        done={stocktake.checked}
                        total={stocktake.items}
                    />
                    {stocktake.cancel_reason && (
                        <p className="text-sm">
                            Dibatalkan: {stocktake.cancel_reason}
                        </p>
                    )}
                </section>

                {summary && (
                    <section className="space-y-3 rounded-xl border p-5">
                        <h2 className="text-base font-semibold">
                            Hasil penutupan
                            {stocktake.closer && ` · ${stocktake.closer}`}
                            {stocktake.closed_at &&
                                `, ${formatDate(stocktake.closed_at)}`}
                        </h2>
                        <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                            <Stat label="Sesuai" value={summary.matched} />
                            <Stat
                                label="Kondisi diperbarui"
                                value={summary.condition}
                            />
                            <Stat label="Dipindah" value={summary.moved} />
                            <Stat
                                label="Hilang/kurang"
                                value={summary.missing}
                            />
                            <Stat label="Belum dicek" value={summary.pending} />
                            <Stat
                                label="Berubah selama opname"
                                value={summary.changed}
                            />
                            <Stat
                                label="Jumlah lebih"
                                value={summary.surplus}
                            />
                        </dl>
                        {stocktake.writeoff_id && (
                            <p className="text-sm">
                                Pengajuan penghapusan Hilang:{' '}
                                <Link
                                    href={`/sarpras/penghapusan/${stocktake.writeoff_id}`}
                                    className="font-mono font-medium text-primary hover:underline"
                                >
                                    {stocktake.writeoff_number}
                                </Link>{' '}
                                (menunggu persetujuan)
                            </p>
                        )}
                        {summary.warnings.length > 0 && (
                            <ul className="space-y-1 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm dark:border-amber-900 dark:bg-amber-950/40">
                                {summary.warnings.map((warning) => (
                                    <li key={warning} className="flex gap-2">
                                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                                        <span className="break-words">
                                            {warning}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                <section className="rounded-xl border">
                    <h2 className="border-b px-5 py-3 text-base font-semibold">
                        Ruangan ({stocktake.rooms_done} dari{' '}
                        {stocktake.rooms.length} selesai)
                    </h2>
                    <ul className="divide-y">
                        {stocktake.rooms.map((room) => (
                            <li key={room.id}>
                                <Link
                                    href={`/sarpras/opname/${stocktake.id}/ruang/${room.id}`}
                                    className="flex items-center justify-between gap-3 px-5 py-3 hover:bg-muted/40"
                                >
                                    <div className="min-w-0">
                                        <p className="flex items-center gap-1.5 font-medium break-words">
                                            {room.done && (
                                                <CheckCircle2 className="size-4 shrink-0 text-emerald-600" />
                                            )}
                                            {room.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {room.checked} dari {room.total}{' '}
                                            dicek
                                            {room.missing > 0 &&
                                                ` · ${room.missing} tidak ada`}
                                            {room.found_here > 0 &&
                                                ` · ${room.found_here} dari ruangan lain`}
                                            {room.done &&
                                                room.done_by &&
                                                ` · selesai (${room.done_by})`}
                                        </p>
                                    </div>
                                    <span className="flex shrink-0 items-center gap-1 text-sm text-primary">
                                        {room.can_fill ? 'Isi lembar' : 'Lihat'}
                                        <ChevronRight className="size-4" />
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>

                {stocktake.findings.length > 0 && (
                    <section className="rounded-xl border">
                        <h2 className="border-b px-5 py-3 text-base font-semibold">
                            Temuan ({stocktake.findings.length})
                        </h2>
                        <ul className="divide-y">
                            {stocktake.findings.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-start justify-between gap-3 px-5 py-3 text-sm"
                                >
                                    <div className="min-w-0">
                                        <Link
                                            href={`/sarpras/aset/${item.asset_id}`}
                                            className="font-mono text-xs text-primary hover:underline"
                                        >
                                            <AssetCode code={item.code} />
                                        </Link>
                                        <p className="font-medium break-words">
                                            {item.name}
                                        </p>
                                        <p className="text-xs break-words text-muted-foreground">
                                            {item.room} · tercatat{' '}
                                            {countText(item.expected)}
                                            {item.counted &&
                                                ` · dihitung ${countText(item.counted)}`}
                                        </p>
                                    </div>
                                    <span className="shrink-0 text-right text-xs font-medium">
                                        {item.result_label}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

function Stat({ label, value }: { label: string; value: number }) {
    return (
        <div className="rounded-lg border p-3">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-xl font-semibold tabular-nums">{value}</dd>
        </div>
    );
}
