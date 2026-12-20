import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { formatNumber } from '@/components/inventory/format';
import type {
    RequestDetail,
    RequestLine,
} from '@/components/inventory/stock-activity';
import {
    RequestLines,
    RequestSummary,
} from '@/components/inventory/stock-activity';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Props = {
    request: RequestDetail;
    lines: RequestLine[];
    warehouses: (Option & { owner: string })[];
    /** Saldo lembaga permintaan: gudang → barang → jumlah. */
    stock: Record<string, Record<string, number>>;
};

/**
 * Permintaan barang sisi petugas (PRD-013 §8.5, IV-4b). Diajukan → Serahkan (pilih gudang; jumlah per baris
 * ≤ diminta & ≤ saldo, boleh 0, minimal satu > 0; sekali saja) atau Tolak (alasan wajib).
 */
export default function InventoryRequestShow({
    request,
    lines,
    warehouses,
    stock,
}: Props) {
    const pending = request.status === 'DIAJUKAN';

    return (
        <>
            <Head title={`Permintaan ${request.requester}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/stok?tab=permintaan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke permintaan
                </Link>

                <RequestSummary request={request}>
                    {pending && (
                        <ConfirmAction
                            trigger={<Button variant="outline">Tolak</Button>}
                            title="Tolak permintaan?"
                            description={`${request.requester} akan melihat alasan penolakan.`}
                            action={`/sarpras/permintaan/${request.id}/tolak`}
                            confirmLabel="Tolak permintaan"
                            errorBag="reject"
                            reason={{
                                label: 'Alasan penolakan',
                                max: 300,
                                placeholder:
                                    'mis. Stok habis, tunggu pembelian',
                                required: true,
                            }}
                        />
                    )}
                    {request.issue_id && (
                        <Button variant="outline" asChild>
                            <Link href={`/sarpras/keluar/${request.issue_id}`}>
                                Lihat barang keluar
                            </Link>
                        </Button>
                    )}
                </RequestSummary>

                {pending ? (
                    <FulfillForm
                        request={request}
                        lines={lines}
                        warehouses={warehouses}
                        stock={stock}
                    />
                ) : (
                    <RequestLines lines={lines} />
                )}
            </div>
        </>
    );
}

function FulfillForm({ request, lines, warehouses, stock }: Props) {
    const [warehouseId, setWarehouseId] = useState(
        warehouses.length === 1 ? warehouses[0].value : '',
    );
    const defaults = (warehouse: string) =>
        Object.fromEntries(
            lines.map((line) => [
                line.id,
                String(
                    Math.min(
                        line.quantity,
                        stock[warehouse]?.[line.supply_id] ?? 0,
                    ),
                ),
            ]),
        );
    const [given, setGiven] = useState<Record<string, string>>(() =>
        defaults(warehouseId),
    );
    const total = Object.values(given).reduce(
        (sum, value) => sum + (Number.parseInt(value, 10) || 0),
        0,
    );

    return (
        <Form
            action={`/sarpras/permintaan/${request.id}/serahkan`}
            method="post"
            errorBag="fulfill"
            className="flex flex-col gap-4"
            options={{ preserveScroll: true }}
        >
            {({ processing, errors }) => {
                const fieldErrors = errors as Record<
                    string,
                    string | undefined
                >;

                return (
                    <>
                        <section className="space-y-4 rounded-xl border p-5">
                            <h2 className="text-base font-semibold">
                                Serahkan
                            </h2>
                            <div className="grid gap-1.5 sm:max-w-sm">
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Dari gudang
                                    <select
                                        name="location_id"
                                        value={warehouseId}
                                        onChange={(event) => {
                                            setWarehouseId(event.target.value);
                                            setGiven(
                                                defaults(event.target.value),
                                            );
                                        }}
                                        className={selectClass}
                                        required
                                    >
                                        <option value="" disabled>
                                            Pilih gudang
                                        </option>
                                        {warehouses.map((warehouse) => (
                                            <option
                                                key={warehouse.value}
                                                value={warehouse.value}
                                            >
                                                {warehouse.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                {warehouses.length === 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Belum ada gudang untuk lembaga ini.
                                    </p>
                                )}
                                <InputError message={errors.location_id} />
                            </div>
                            <InputError message={errors.given} />
                            <ul className="divide-y rounded-lg border">
                                {lines.map((line) => {
                                    const available =
                                        stock[warehouseId]?.[line.supply_id] ??
                                        0;
                                    const max = Math.min(
                                        line.quantity,
                                        available,
                                    );

                                    return (
                                        <li
                                            key={line.id}
                                            className="grid gap-3 p-4 sm:grid-cols-[1fr_10rem] sm:items-center"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium break-words">
                                                    {line.supply}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    Diminta{' '}
                                                    {formatNumber(
                                                        line.quantity,
                                                    )}{' '}
                                                    {line.unit}
                                                    {warehouseId !== '' &&
                                                        ` · sisa di gudang ${formatNumber(available)}`}
                                                </p>
                                            </div>
                                            <div className="grid gap-1">
                                                <label className="grid gap-1 text-xs text-muted-foreground">
                                                    Diberikan ({line.unit})
                                                    <Input
                                                        type="number"
                                                        inputMode="numeric"
                                                        name={`given[${line.id}]`}
                                                        min={0}
                                                        max={max}
                                                        value={
                                                            given[line.id] ??
                                                            '0'
                                                        }
                                                        onChange={(event) =>
                                                            setGiven(
                                                                (current) => ({
                                                                    ...current,
                                                                    [line.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        required
                                                    />
                                                </label>
                                                <InputError
                                                    message={
                                                        fieldErrors[
                                                            `given.${line.id}`
                                                        ]
                                                    }
                                                />
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                            <p className="text-xs text-muted-foreground">
                                Isi 0 untuk barang yang tidak tersedia.
                                Penyerahan hanya sekali; sisa yang tidak
                                diberikan tidak menunggu.
                            </p>
                        </section>

                        <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                            <div className="text-sm">
                                <p>
                                    Diberikan{' '}
                                    <span className="font-semibold">
                                        {formatNumber(total)}
                                    </span>{' '}
                                    unit total
                                </p>
                                <InputError message={errors.form} />
                            </div>
                            <Button
                                type="submit"
                                disabled={
                                    processing ||
                                    warehouseId === '' ||
                                    total === 0
                                }
                            >
                                Serahkan
                            </Button>
                        </section>
                    </>
                );
            }}
        </Form>
    );
}
