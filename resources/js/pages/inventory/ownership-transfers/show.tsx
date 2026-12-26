import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Check, Printer } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { AssetCode } from '@/components/inventory/asset';
import type { Option } from '@/components/inventory/asset';
import {
    formatDate,
    formatNumber,
    formatRupiah,
} from '@/components/inventory/format';
import { conditionText } from '@/components/inventory/maintenance';
import type { ConditionCount } from '@/components/inventory/maintenance';
import { OwnershipStatusBadge } from '@/components/inventory/ownership-transfers';
import type { OwnershipTransferRow } from '@/components/inventory/ownership-transfers';
import { PrintLabelsForm } from '@/components/inventory/print-labels-form';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';

type Item = {
    asset_id: string;
    old_code: string;
    name: string;
    tracking: string;
    qty: ConditionCount;
    quantity: number;
    value: number | null;
    new_asset_id: string | null;
    new_code: string | null;
};

type Detail = OwnershipTransferRow & {
    reason: string;
    reject_reason: string | null;
    decider: string | null;
    decided_at: string | null;
    received_on: string | null;
    to_location: string | null;
};

const BASE = '/sarpras/mutasi/kepemilikan';

/**
 * Detail pindah kepemilikan (PRD-013 §16.2, §16.5, IV-12a): lembaga asal → tujuan, barang (kode lama → kode baru
 * sesudah diterima), alasan. Terima (pop-up ruangan tujuan) / Tolak = petugas lembaga tujuan; Batalkan = pengaju.
 */
export default function OwnershipTransferShow({
    transfer,
    items,
    canAccept,
    canCancel,
    acceptRooms,
    labelAssetIds,
    canPrintReport,
    csrfToken,
}: {
    transfer: Detail;
    items: Item[];
    canAccept: boolean;
    canCancel: boolean;
    acceptRooms: Option[];
    /** IV-12b: aset hasil yang labelnya bisa dicetak pengguna ini. */
    labelAssetIds: string[];
    canPrintReport: boolean;
    csrfToken: string;
}) {
    const [accepting, setAccepting] = useState(false);

    return (
        <>
            <Head title={`Pindah kepemilikan ${transfer.number}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/mutasi?tab=kepemilikan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke pindah kepemilikan
                </Link>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                            <p className="text-sm text-muted-foreground">
                                Pindah kepemilikan ·{' '}
                                {formatDate(transfer.created_at.slice(0, 10))}
                            </p>
                            <h1 className="font-mono text-2xl font-semibold">
                                {transfer.number}
                            </h1>
                            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                <OwnershipStatusBadge
                                    status={transfer.status}
                                    label={transfer.status_label}
                                />
                                <span className="break-words">
                                    {transfer.from} → {transfer.to}
                                </span>
                            </div>
                        </div>
                        {canPrintReport && (
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" asChild>
                                    <a
                                        href={`${BASE}/${transfer.id}/berita-acara`}
                                    >
                                        <Printer />
                                        Cetak berita acara
                                    </a>
                                </Button>
                                {labelAssetIds.length > 0 && (
                                    <PrintLabelsForm
                                        assetIds={labelAssetIds}
                                        csrfToken={csrfToken}
                                        back={`${BASE}/${transfer.id}`}
                                        label={`Cetak label (${labelAssetIds.length})`}
                                    />
                                )}
                            </div>
                        )}
                        {(canAccept || canCancel) && (
                            <div className="flex flex-wrap gap-2">
                                {canAccept && (
                                    <>
                                        <Button
                                            onClick={() => setAccepting(true)}
                                        >
                                            <Check />
                                            Terima
                                        </Button>
                                        <ConfirmAction
                                            trigger={
                                                <Button variant="outline">
                                                    Tolak
                                                </Button>
                                            }
                                            title="Tolak pengajuan?"
                                            description={`Barang tetap milik ${transfer.from} dan tidak terkunci lagi.`}
                                            action={`${BASE}/${transfer.id}/tolak`}
                                            confirmLabel="Tolak pengajuan"
                                            errorBag="reject"
                                            reason={{
                                                label: 'Alasan penolakan',
                                                max: 300,
                                                placeholder:
                                                    'Mis. ruangan lab belum siap',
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
                                        description="Barang tidak terkunci lagi. Anda bisa mengajukan lagi kapan saja."
                                        action={`${BASE}/${transfer.id}/batalkan`}
                                        confirmLabel="Batalkan pengajuan"
                                        errorBag="cancel"
                                    />
                                )}
                            </div>
                        )}
                    </div>

                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <Field label="Lembaga asal">{transfer.from}</Field>
                        <Field label="Lembaga tujuan">{transfer.to}</Field>
                        <Field label="Jumlah">
                            {formatNumber(transfer.items)} barang ·{' '}
                            {formatNumber(transfer.quantity)} buah
                        </Field>
                        <Field label="Total nilai perolehan">
                            {formatRupiah(transfer.total_value)}
                        </Field>
                        <Field label="Diajukan oleh">
                            {transfer.submitter ?? '—'}
                        </Field>
                        {transfer.status === 'DITERIMA' && (
                            <Field label="Diterima">
                                {transfer.received_on
                                    ? formatDate(transfer.received_on)
                                    : '—'}{' '}
                                · {transfer.decider ?? '—'} · ke{' '}
                                {transfer.to_location ?? '—'}
                            </Field>
                        )}
                        {transfer.status === 'DITOLAK' && (
                            <Field label="Ditolak">
                                {transfer.decider ?? '—'}:{' '}
                                {transfer.reject_reason}
                            </Field>
                        )}
                        <Field label="Alasan" wide>
                            {transfer.reason}
                        </Field>
                    </dl>

                    {transfer.status === 'DITERIMA' && (
                        <p className="rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm dark:border-sky-900 dark:bg-sky-950/40">
                            Barang sudah berkode lembaga tujuan. Ganti label
                            lamanya dengan label baru (Cetak label); QR lama
                            tetap mengarah ke aset yang sama.
                        </p>
                    )}
                </section>

                <section className="rounded-xl border">
                    <h2 className="border-b px-5 py-3 text-base font-semibold">
                        Barang ({formatNumber(items.length)})
                    </h2>
                    <ul className="divide-y">
                        {items.map((item) => (
                            <li
                                key={item.asset_id}
                                className="flex items-start justify-between gap-3 px-5 py-3"
                            >
                                <div className="min-w-0 space-y-0.5">
                                    <p className="font-mono text-xs break-words">
                                        <Link
                                            href={`/sarpras/aset/${item.asset_id}`}
                                            className="text-primary hover:underline"
                                        >
                                            <AssetCode code={item.old_code} />
                                        </Link>
                                        {item.new_code && (
                                            <>
                                                {' → '}
                                                <Link
                                                    href={`/sarpras/aset/${item.new_asset_id ?? item.asset_id}`}
                                                    className="font-semibold text-primary hover:underline"
                                                >
                                                    <AssetCode
                                                        code={item.new_code}
                                                    />
                                                </Link>
                                            </>
                                        )}
                                    </p>
                                    <p className="font-medium break-words">
                                        {item.name}
                                    </p>
                                    <p className="text-xs break-words text-muted-foreground">
                                        {item.tracking === 'KOLEKTIF'
                                            ? conditionText(item.qty)
                                            : conditionText(item.qty).replace(
                                                  /^1 /,
                                                  '',
                                              )}
                                    </p>
                                </div>
                                <p className="shrink-0 text-right text-sm font-medium">
                                    {item.value === null
                                        ? '—'
                                        : formatRupiah(item.value)}
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>

            {canAccept && (
                <FormDialog
                    open={accepting}
                    onOpenChange={setAccepting}
                    title={`Terima ${transfer.number}`}
                    description={`Barang menjadi milik ${transfer.to} dengan kode baru, tercatat hari ini. Pilih ruangan tempat barang ditaruh.`}
                >
                    <Form
                        action={`${BASE}/${transfer.id}/terima`}
                        method="post"
                        errorBag="accept"
                        onSuccess={() => setAccepting(false)}
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Ruangan tujuan
                                    <select
                                        name="location_id"
                                        defaultValue=""
                                        required
                                        className={selectClass}
                                    >
                                        <option value="" disabled>
                                            {acceptRooms.length === 0
                                                ? 'Belum ada ruangan untuk lembaga ini'
                                                : 'Pilih ruangan'}
                                        </option>
                                        {acceptRooms.map((room) => (
                                            <option
                                                key={room.value}
                                                value={room.value}
                                            >
                                                {room.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <InputError message={errors.location_id} />
                                <InputError message={errors.accept} />
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing ||
                                            acceptRooms.length === 0
                                        }
                                    >
                                        Terima barang
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setAccepting(false)}
                                    >
                                        Batal
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </FormDialog>
            )}
        </>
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
        <div className={wide ? 'space-y-0.5 sm:col-span-2' : 'space-y-0.5'}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{children}</dd>
        </div>
    );
}
