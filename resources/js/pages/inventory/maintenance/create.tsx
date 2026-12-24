import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { AssetCode } from '@/components/inventory/asset';
import type { Option } from '@/components/inventory/asset';
import { formatNumber } from '@/components/inventory/format';
import type { ConditionCount } from '@/components/inventory/maintenance';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type Props = {
    asset: {
        id: string;
        code: string;
        name: string;
        tracking: string;
        location: string;
        status: string;
        status_label: string;
        condition: string;
        free: ConditionCount;
    };
    report: {
        id: string;
        severity: string | null;
        severity_label: string | null;
        quantity: number | null;
    } | null;
    kinds: Option[];
    handlers: Option[];
    today: string;
    backdateDays: number;
};

const textareaClass =
    'min-h-20 w-full rounded-md border border-input bg-transparent px-3.5 py-2.5 text-base outline-none transition-colors placeholder:text-muted-foreground hover:border-foreground/60 focus-visible:border-primary focus-visible:ring-1 focus-visible:ring-primary md:text-sm';

function minusDays(date: string, days: number): string {
    const value = new Date(`${date}T00:00:00`);
    value.setDate(value.getDate() - days);

    return `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`;
}

/**
 * Mulai perawatan (PRD-013 §10.2, IV-6b): dari detail aset atau laporan kerusakan Diterima. Per unit: jumlahnya 1
 * otomatis; kolektif: jumlah per kondisi (Perbaikan dari yang rusak, Servis rutin dari yang Baik).
 */
export default function MaintenanceCreate({
    asset,
    report,
    kinds,
    handlers,
    today,
    backdateDays,
}: Props) {
    const unitBroken = asset.tracking === 'UNIT' && asset.condition !== 'BAIK';
    const [kind, setKind] = useState(
        report !== null || unitBroken ? 'PERBAIKAN' : 'SERVIS_RUTIN',
    );
    const [handler, setHandler] = useState('INTERNAL');
    const kolektif = asset.tracking === 'KOLEKTIF';
    const back = report
        ? `/sarpras/kerusakan/${report.id}`
        : `/sarpras/aset/${asset.id}`;
    const reportMinor =
        report?.severity === 'RUSAK_RINGAN'
            ? Math.min(report.quantity ?? 0, asset.free.minor)
            : 0;
    const reportMajor =
        report?.severity === 'RUSAK_BERAT'
            ? Math.min(report.quantity ?? 0, asset.free.major)
            : 0;

    return (
        <>
            <Head title={`Mulai perawatan ${asset.code}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Link
                    href={back}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali
                </Link>

                <Heading
                    title="Mulai perawatan"
                    description="Selama dirawat, barang tidak bisa dipinjam, dipindah, atau dikoreksi kondisinya. Kondisi baru dicatat saat perawatan selesai."
                />

                <Form
                    action="/sarpras/perawatan"
                    method="post"
                    errorBag="maintenance"
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="asset_id"
                                value={asset.id}
                            />
                            {report && (
                                <input
                                    type="hidden"
                                    name="report_id"
                                    value={report.id}
                                />
                            )}

                            <section className="space-y-1 rounded-xl border p-4">
                                <p className="font-mono text-xs text-muted-foreground">
                                    <AssetCode code={asset.code} />
                                </p>
                                <p className="font-semibold break-words">
                                    {asset.name}
                                </p>
                                <p className="text-sm break-words text-muted-foreground">
                                    {asset.location}
                                </p>
                                {report && (
                                    <p className="text-sm">
                                        Menindaklanjuti laporan kerusakan:{' '}
                                        {report.severity_label}
                                        {kolektif &&
                                            ` · ${formatNumber(report.quantity ?? 0)} buah`}
                                    </p>
                                )}
                                <InputError
                                    message={
                                        errors.asset_id ?? errors.report_id
                                    }
                                />
                            </section>

                            <section className="space-y-4 rounded-xl border p-4">
                                <h2 className="text-base font-semibold">
                                    Perawatan
                                </h2>
                                {report === null ? (
                                    <div
                                        role="radiogroup"
                                        aria-label="Jenis perawatan"
                                        className="grid gap-2 sm:grid-cols-2"
                                    >
                                        {kinds.map((option) => (
                                            <label
                                                key={option.value}
                                                className={cn(
                                                    'flex min-h-12 cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm',
                                                    kind === option.value &&
                                                        'border-primary bg-primary/5',
                                                )}
                                            >
                                                <input
                                                    type="radio"
                                                    name="kind"
                                                    value={option.value}
                                                    className="mt-0.5 accent-primary"
                                                    checked={
                                                        kind === option.value
                                                    }
                                                    onChange={() =>
                                                        setKind(option.value)
                                                    }
                                                />
                                                <span>
                                                    <span className="block font-medium">
                                                        {option.label}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {option.value ===
                                                        'PERBAIKAN'
                                                            ? 'Barang rusak diperbaiki.'
                                                            : 'Perawatan berkala barang Baik, mis. servis AC.'}
                                                    </span>
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                ) : (
                                    <input
                                        type="hidden"
                                        name="kind"
                                        value="PERBAIKAN"
                                    />
                                )}
                                <InputError message={errors.kind} />

                                {kolektif && kind === 'PERBAIKAN' && (
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-1.5 text-sm font-medium">
                                            Rusak ringan diperbaiki
                                            <Input
                                                type="number"
                                                name="qty_minor"
                                                inputMode="numeric"
                                                min={0}
                                                max={asset.free.minor}
                                                defaultValue={reportMinor}
                                            />
                                            <span className="text-xs font-normal text-muted-foreground">
                                                Belum dirawat:{' '}
                                                {formatNumber(asset.free.minor)}
                                            </span>
                                            <InputError
                                                message={errors.qty_minor}
                                            />
                                        </label>
                                        <label className="grid gap-1.5 text-sm font-medium">
                                            Rusak berat diperbaiki
                                            <Input
                                                type="number"
                                                name="qty_major"
                                                inputMode="numeric"
                                                min={0}
                                                max={asset.free.major}
                                                defaultValue={reportMajor}
                                            />
                                            <span className="text-xs font-normal text-muted-foreground">
                                                Belum dirawat:{' '}
                                                {formatNumber(asset.free.major)}
                                            </span>
                                            <InputError
                                                message={errors.qty_major}
                                            />
                                        </label>
                                    </div>
                                )}
                                {kolektif && kind === 'SERVIS_RUTIN' && (
                                    <label className="grid gap-1.5 text-sm font-medium sm:max-w-xs">
                                        Jumlah diservis
                                        <Input
                                            type="number"
                                            name="qty_good"
                                            inputMode="numeric"
                                            min={1}
                                            max={Math.max(1, asset.free.good)}
                                            defaultValue={Math.max(
                                                1,
                                                asset.free.good,
                                            )}
                                            required
                                        />
                                        <span className="text-xs font-normal text-muted-foreground">
                                            Baik yang tidak dipinjam:{' '}
                                            {formatNumber(asset.free.good)}
                                        </span>
                                        <InputError message={errors.qty_good} />
                                    </label>
                                )}

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <label className="grid gap-1.5 text-sm font-medium">
                                        Dikerjakan oleh
                                        <select
                                            name="handled_by"
                                            value={handler}
                                            onChange={(event) =>
                                                setHandler(event.target.value)
                                            }
                                            className={selectClass}
                                        >
                                            {handlers.map((option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={errors.handled_by}
                                        />
                                    </label>
                                    <label className="grid gap-1.5 text-sm font-medium">
                                        Tanggal mulai
                                        <Input
                                            type="date"
                                            name="started_on"
                                            defaultValue={today}
                                            max={today}
                                            min={minusDays(today, backdateDays)}
                                            required
                                        />
                                        <InputError
                                            message={errors.started_on}
                                        />
                                    </label>
                                </div>
                                {handler === 'VENDOR' && (
                                    <label className="grid gap-1.5 text-sm font-medium">
                                        Nama vendor
                                        <Input
                                            name="vendor_name"
                                            maxLength={150}
                                            placeholder="Mis. CV Sinar Teknik"
                                            required
                                        />
                                        <InputError
                                            message={errors.vendor_name}
                                        />
                                    </label>
                                )}
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Catatan (opsional)
                                    <textarea
                                        name="note"
                                        maxLength={300}
                                        className={textareaClass}
                                        placeholder="Mis. dibawa ke bengkel, perkiraan selesai 1 minggu"
                                    />
                                    <InputError message={errors.note} />
                                </label>
                            </section>

                            <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-end gap-3 rounded-xl border bg-background p-4 shadow-sm">
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Menyimpan…'
                                        : 'Mulai perawatan'}
                                </Button>
                            </section>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
