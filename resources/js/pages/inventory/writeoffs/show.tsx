import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileText, Printer } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import { AssetCode } from '@/components/inventory/asset';
import {
    formatDate,
    formatNumber,
    formatRupiah,
} from '@/components/inventory/format';
import { conditionText } from '@/components/inventory/maintenance';
import type { ConditionCount } from '@/components/inventory/maintenance';
import { WriteoffStatusBadge } from '@/components/inventory/writeoff';
import type { WriteoffRow } from '@/components/inventory/writeoff';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Item = {
    asset_id: string;
    code: string;
    name: string;
    tracking: string;
    location: string;
    asset_status_label: string;
    qty: ConditionCount;
    quantity: number;
    unit_value: number | null;
    value: number;
};

type Detail = WriteoffRow & {
    explanation: string;
    method_label: string | null;
    proceeds: number | null;
    first_decider: string | null;
    first_decided_at: string | null;
    first_note: string | null;
    limit_applied: number | null;
    decider: string | null;
    decided_at: string | null;
    decision_note: string | null;
    item_list: Item[];
    files: { id: string; name: string; is_pdf: boolean; size: number }[];
};

/**
 * Detail pengajuan penghapusan (PRD-013 §11.2, §11.4, IV-7a): barang & nilai, alasan, cara, jejak persetujuan dua
 * tahap; Setujui / Tolak (penyetuju), Batalkan (pengaju). IV-7b: lampiran & Cetak berita acara (bila Disetujui).
 */
export default function WriteoffShow({
    writeoff,
    canDecide,
    canCancel,
}: {
    writeoff: Detail;
    canDecide: boolean;
    canCancel: boolean;
}) {
    const awaitingFoundation = writeoff.status === 'MENUNGGU_YAYASAN';

    return (
        <>
            <Head title={`Penghapusan ${writeoff.number}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/penghapusan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke penghapusan
                </Link>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                            <p className="text-sm text-muted-foreground">
                                Pengajuan penghapusan ·{' '}
                                {formatDate(writeoff.created_at)}
                            </p>
                            <h1 className="font-mono text-2xl font-semibold">
                                {writeoff.number}
                            </h1>
                            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                <WriteoffStatusBadge
                                    status={writeoff.status}
                                    label={writeoff.status_label}
                                />
                                <span className="break-words">
                                    {writeoff.organization}
                                </span>
                            </div>
                        </div>
                        {(canDecide ||
                            canCancel ||
                            writeoff.status === 'DISETUJUI') && (
                            <div className="flex flex-wrap gap-2">
                                {writeoff.status === 'DISETUJUI' && (
                                    <Button variant="outline" asChild>
                                        <a
                                            href={`/sarpras/penghapusan/${writeoff.id}/berita-acara`}
                                        >
                                            <Printer />
                                            Cetak berita acara
                                        </a>
                                    </Button>
                                )}
                                {canDecide && (
                                    <>
                                        <ConfirmAction
                                            trigger={<Button>Setujui</Button>}
                                            title={
                                                awaitingFoundation
                                                    ? 'Setujui sebagai Yayasan?'
                                                    : 'Setujui penghapusan?'
                                            }
                                            description={
                                                awaitingFoundation
                                                    ? 'Persetujuan final. Barang langsung berstatus Dihapuskan/Hilang dan keluar dari daftar aktif.'
                                                    : 'Bila total nilai di atas batas lembaga, pengajuan diteruskan ke penyetuju Yayasan. Bila tidak, barang langsung berstatus Dihapuskan/Hilang.'
                                            }
                                            action={`/sarpras/penghapusan/${writeoff.id}/setujui`}
                                            confirmLabel="Setujui"
                                            errorBag="decision"
                                            reason={{
                                                label: 'Catatan (opsional)',
                                                name: 'note',
                                                max: 300,
                                                placeholder:
                                                    'Mis. sudah dicek fisiknya',
                                                required: false,
                                            }}
                                        />
                                        <ConfirmAction
                                            trigger={
                                                <Button variant="outline">
                                                    Tolak
                                                </Button>
                                            }
                                            title="Tolak pengajuan?"
                                            description="Barang kembali aktif seperti sebelum diajukan."
                                            action={`/sarpras/penghapusan/${writeoff.id}/tolak`}
                                            confirmLabel="Tolak pengajuan"
                                            errorBag="reject"
                                            reason={{
                                                label: 'Alasan penolakan',
                                                max: 300,
                                                placeholder:
                                                    'Mis. masih bisa diperbaiki vendor',
                                                required: true,
                                            }}
                                        />
                                    </>
                                )}
                                {canCancel && (
                                    <ConfirmAction
                                        trigger={
                                            <Button variant="outline">
                                                Batalkan
                                            </Button>
                                        }
                                        title="Batalkan pengajuan?"
                                        description="Barang kembali aktif. Anda bisa mengajukan lagi kapan saja."
                                        action={`/sarpras/penghapusan/${writeoff.id}/batalkan`}
                                        confirmLabel="Batalkan pengajuan"
                                        errorBag="cancel"
                                    />
                                )}
                            </div>
                        )}
                    </div>

                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <Field label="Alasan">{writeoff.reason_label}</Field>
                        <Field label="Cara penghapusan">
                            {writeoff.method_label ?? '— (barang hilang)'}
                            {writeoff.proceeds !== null &&
                                ` · hasil ${formatRupiah(writeoff.proceeds)} (catatan)`}
                        </Field>
                        <Field label="Total nilai perolehan">
                            {formatRupiah(writeoff.total_value)}
                        </Field>
                        <Field label="Diajukan oleh">
                            {writeoff.submitter ?? '—'}
                        </Field>
                        <Field label="Uraian" wide>
                            {writeoff.explanation}
                        </Field>
                    </dl>
                </section>

                <section className="rounded-xl border">
                    <h2 className="border-b px-5 py-3 text-base font-semibold">
                        Barang ({formatNumber(writeoff.item_list.length)})
                    </h2>
                    <ul className="divide-y">
                        {writeoff.item_list.map((item) => (
                            <li
                                key={item.asset_id}
                                className="flex items-start justify-between gap-3 px-5 py-3"
                            >
                                <div className="min-w-0 space-y-0.5">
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
                                        {item.tracking === 'KOLEKTIF'
                                            ? conditionText(item.qty)
                                            : conditionText(item.qty).replace(
                                                  /^1 /,
                                                  '',
                                              )}{' '}
                                        · {item.location} · sekarang{' '}
                                        {item.asset_status_label}
                                    </p>
                                </div>
                                <p className="shrink-0 text-right text-sm font-medium">
                                    {formatRupiah(item.value)}
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>

                {writeoff.files.length > 0 && (
                    <section className="space-y-3 rounded-xl border p-5">
                        <h2 className="text-base font-semibold">Lampiran</h2>
                        <ul className="grid gap-2 sm:grid-cols-3">
                            {writeoff.files.map((file) => {
                                const url = `/sarpras/penghapusan/${writeoff.id}/lampiran/${file.id}`;

                                return (
                                    <li key={file.id}>
                                        <a
                                            href={url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="flex items-center gap-2 overflow-hidden rounded-lg border p-2 text-sm hover:bg-muted/40"
                                        >
                                            {file.is_pdf ? (
                                                <FileText className="size-10 shrink-0 text-muted-foreground" />
                                            ) : (
                                                <img
                                                    src={url}
                                                    alt=""
                                                    loading="lazy"
                                                    className="size-10 shrink-0 rounded object-cover"
                                                />
                                            )}
                                            <span className="min-w-0 truncate">
                                                {file.name}
                                            </span>
                                        </a>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}

                <section className="space-y-3 rounded-xl border p-5">
                    <h2 className="text-base font-semibold">
                        Jejak persetujuan
                    </h2>
                    <ol className="space-y-3 text-sm">
                        <Step
                            done
                            title={`Diajukan${writeoff.submitter ? ` oleh ${writeoff.submitter}` : ''}`}
                            date={writeoff.created_at}
                        />
                        {writeoff.first_decider && (
                            <Step
                                done
                                title={`Disetujui lembaga oleh ${writeoff.first_decider}`}
                                date={writeoff.first_decided_at}
                                note={[
                                    writeoff.limit_applied !== null
                                        ? `Total di atas batas ${formatRupiah(writeoff.limit_applied)}, diteruskan ke Yayasan.`
                                        : null,
                                    writeoff.first_note,
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                            />
                        )}
                        {writeoff.status === 'DIAJUKAN' && (
                            <Step title="Menunggu persetujuan pimpinan lembaga" />
                        )}
                        {awaitingFoundation && (
                            <Step title="Menunggu persetujuan Yayasan" />
                        )}
                        {writeoff.decided_at && (
                            <Step
                                done
                                title={`${writeoff.status_label}${writeoff.decider ? ` oleh ${writeoff.decider}` : ''}`}
                                date={writeoff.decided_at}
                                note={writeoff.decision_note}
                            />
                        )}
                    </ol>
                </section>
            </div>
        </>
    );
}

function Step({
    title,
    date,
    note,
    done = false,
}: {
    title: string;
    date?: string | null;
    note?: string | null;
    done?: boolean;
}) {
    return (
        <li className="flex gap-3">
            <span
                aria-hidden
                className={cn(
                    'mt-1.5 size-2.5 shrink-0 rounded-full',
                    done ? 'bg-primary' : 'border-2 border-muted-foreground/50',
                )}
            />
            <div className="min-w-0">
                <p
                    className={cn(
                        'font-medium',
                        !done && 'text-muted-foreground',
                    )}
                >
                    {title}
                </p>
                {date && (
                    <p className="text-xs text-muted-foreground">
                        {formatDate(date)}
                    </p>
                )}
                {note && <p className="break-words">{note}</p>}
            </div>
        </li>
    );
}

function Field({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={cn('min-w-0', wide && 'sm:col-span-2')}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{children}</dd>
        </div>
    );
}
