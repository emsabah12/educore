import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileText, Paperclip, X } from 'lucide-react';
import { useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { AssetCode } from '@/components/inventory/asset';
import type { Option } from '@/components/inventory/asset';
import { formatNumber, formatRupiah } from '@/components/inventory/format';
import { RemoteSearch } from '@/components/inventory/loan';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PhotoError, prepareReportPhoto } from '@/lib/photo';
import { cn } from '@/lib/utils';

type Candidate = {
    id: string;
    code: string;
    name: string;
    tracking: string;
    organization_id: string;
    location: string;
    unit_value: number | null;
    free: { good: number; minor: number; major: number };
    total: number;
};

type Line = Candidate & { good: number; minor: number; major: number };

type Props = {
    preselected: Candidate[];
    reasons: Option[];
    methods: Option[];
    limits: Record<string, number>;
    maxItems: number;
    maxFiles: number;
    /** IV-10b: dari hasil cek kamar asrama — alasan Hilang, uraian & jumlah terisi. */
    prefill: {
        roomCheckId: string;
        reason: string;
        explanation: string;
        quantities: Record<
            string,
            { good: number; minor: number; major: number }
        >;
    } | null;
};

type Attachment = { file: File; name: string; isPdf: boolean };

const textareaClass =
    'min-h-24 w-full rounded-md border border-input bg-transparent px-3.5 py-2.5 text-base outline-none transition-colors placeholder:text-muted-foreground hover:border-foreground/60 focus-visible:border-primary focus-visible:ring-1 focus-visible:ring-primary md:text-sm';

const searchUrl = (term: string) =>
    `/sarpras/penghapusan/calon-barang?q=${encodeURIComponent(term)}`;
const readAssets = (json: unknown): Candidate[] =>
    (json as { assets?: Candidate[] }).assets ?? [];

/** Jumlah awal per kondisi: per unit seluruhnya; kolektif dimulai dari 0 (petugas mengisi). */
function toLine(item: Candidate, reason: string): Line {
    if (item.tracking === 'UNIT') {
        return { ...item, ...item.free };
    }

    return {
        ...item,
        good: 0,
        minor: 0,
        major: reason === 'RUSAK_BERAT' ? item.free.major : 0,
    };
}

const quantityOf = (line: Line) => line.good + line.minor + line.major;

/**
 * Form pengajuan penghapusan (PRD-013 §11.2, §11.4, IV-7a): barang (dari daftar/detail aset atau cari), jumlah per
 * kondisi untuk kolektif, alasan, uraian, cara & hasil penjualan. Ringkasan total nilai dan keterangan bila perlu
 * persetujuan Yayasan.
 */
export default function WriteoffCreate({
    preselected,
    reasons,
    methods,
    limits,
    maxItems,
    maxFiles,
    prefill,
}: Props) {
    const [attachments, setAttachments] = useState<Attachment[]>([]);
    const [fileError, setFileError] = useState<string | null>(null);
    const [preparing, setPreparing] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);

    // Lampiran (IV-7b): foto diperkecil & dibuang metadatanya di peramban; PDF dikirim apa adanya (maks. 5 MB).
    const addFiles = async (files: FileList | null) => {
        if (!files || files.length === 0) {
            return;
        }

        setFileError(null);
        setPreparing(true);
        const room = maxFiles - attachments.length;
        const next: Attachment[] = [];

        if (files.length > room) {
            setFileError(`Paling banyak ${maxFiles} lampiran.`);
        }

        for (const file of Array.from(files).slice(0, Math.max(0, room))) {
            if (file.type === 'application/pdf') {
                if (file.size > 5 * 1024 * 1024) {
                    setFileError(`${file.name} lebih dari 5 MB.`);
                    continue;
                }

                next.push({ file, name: file.name, isPdf: true });
                continue;
            }

            try {
                const photo = await prepareReportPhoto(file);
                next.push({
                    file: photo,
                    name: file.name.replace(/\.[^.]+$/, '') + '.jpg',
                    isPdf: false,
                });
            } catch (error) {
                setFileError(
                    error instanceof PhotoError
                        ? error.message
                        : 'Lampiran harus foto atau PDF.',
                );
            }
        }

        setAttachments((current) => [...current, ...next]);
        setPreparing(false);

        if (fileInput.current) {
            fileInput.current.value = '';
        }
    };
    const [reason, setReason] = useState(prefill?.reason ?? 'RUSAK_BERAT');
    const [method, setMethod] = useState('DIMUSNAHKAN');
    const [lines, setLines] = useState<Line[]>(() =>
        preselected.map((item) => {
            const wanted = prefill?.quantities[item.id];

            return wanted
                ? {
                      ...item,
                      good: Math.min(item.free.good, wanted.good),
                      minor: Math.min(item.free.minor, wanted.minor),
                      major: Math.min(item.free.major, wanted.major),
                  }
                : toLine(item, prefill?.reason ?? 'RUSAK_BERAT');
        }),
    );
    const organization = lines[0]?.organization_id ?? null;
    const total = lines.reduce(
        (sum, line) => sum + (line.unit_value ?? 0) * quantityOf(line),
        0,
    );
    const limit = organization !== null ? (limits[organization] ?? 0) : 0;
    const escalates = limit > 0 && total > limit;
    const broken = reason === 'RUSAK_BERAT';
    const ready =
        lines.length > 0 && lines.every((line) => quantityOf(line) > 0);

    const update = (
        id: string,
        field: 'good' | 'minor' | 'major',
        value: number,
    ) =>
        setLines((current) =>
            current.map((line) =>
                line.id === id
                    ? {
                          ...line,
                          [field]: Math.max(
                              0,
                              Math.min(line.free[field], value || 0),
                          ),
                      }
                    : line,
            ),
        );

    return (
        <>
            <Head title="Ajukan penghapusan" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/penghapusan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke penghapusan
                </Link>

                <Heading
                    title="Ajukan penghapusan"
                    description="Selama diajukan, barang terkunci (tidak bisa dipinjam, dipindah, atau dirawat). Statusnya berubah sesudah disetujui."
                />

                <Form
                    action="/sarpras/penghapusan"
                    method="post"
                    errorBag="writeoff"
                    transform={(data) => ({
                        ...data,
                        files: attachments.map(
                            (item) =>
                                new File([item.file], item.name, {
                                    type: item.file.type,
                                }),
                        ),
                    })}
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => {
                        const fieldErrors = errors as Record<
                            string,
                            string | undefined
                        >;

                        return (
                            <>
                                {prefill && (
                                    // IV-10b: pengajuan ditautkan ke hasil cek kamar asalnya.
                                    <input
                                        type="hidden"
                                        name="room_check_id"
                                        value={prefill.roomCheckId}
                                    />
                                )}
                                <section className="space-y-4 rounded-xl border p-4">
                                    <h2 className="text-base font-semibold">
                                        Alasan
                                    </h2>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-1.5 text-sm font-medium">
                                            Alasan penghapusan
                                            <select
                                                name="reason"
                                                className={selectClass}
                                                value={reason}
                                                onChange={(event) => {
                                                    const next =
                                                        event.target.value;
                                                    setReason(next);

                                                    // Rusak berat: kolektif hanya dari jumlah Rusak berat.
                                                    if (
                                                        next === 'RUSAK_BERAT'
                                                    ) {
                                                        setLines((current) =>
                                                            current.map(
                                                                (line) =>
                                                                    line.tracking ===
                                                                    'KOLEKTIF'
                                                                        ? {
                                                                              ...line,
                                                                              good: 0,
                                                                              minor: 0,
                                                                          }
                                                                        : line,
                                                            ),
                                                        );
                                                    }
                                                }}
                                            >
                                                {reasons.map((option) => (
                                                    <option
                                                        key={option.value}
                                                        value={option.value}
                                                    >
                                                        {option.label}
                                                    </option>
                                                ))}
                                            </select>
                                            <InputError
                                                message={errors.reason}
                                            />
                                        </label>
                                        {reason !== 'HILANG' && (
                                            <label className="grid gap-1.5 text-sm font-medium">
                                                Cara penghapusan
                                                <select
                                                    name="method"
                                                    className={selectClass}
                                                    value={method}
                                                    onChange={(event) =>
                                                        setMethod(
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    {methods.map((option) => (
                                                        <option
                                                            key={option.value}
                                                            value={option.value}
                                                        >
                                                            {option.label}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError
                                                    message={errors.method}
                                                />
                                            </label>
                                        )}
                                        {reason !== 'HILANG' &&
                                            method === 'DIJUAL' && (
                                                <label className="grid gap-1.5 text-sm font-medium">
                                                    Hasil penjualan (Rp,
                                                    opsional)
                                                    <Input
                                                        name="proceeds"
                                                        inputMode="numeric"
                                                        maxLength={16}
                                                        placeholder="150000"
                                                    />
                                                    <span className="text-xs font-normal text-muted-foreground">
                                                        Catatan saja, tidak
                                                        masuk kas.
                                                    </span>
                                                    <InputError
                                                        message={
                                                            errors.proceeds
                                                        }
                                                    />
                                                </label>
                                            )}
                                    </div>
                                    <label className="grid gap-1.5 text-sm font-medium">
                                        Uraian
                                        <textarea
                                            name="explanation"
                                            defaultValue={prefill?.explanation}
                                            className={textareaClass}
                                            maxLength={500}
                                            required
                                            placeholder={
                                                reason === 'HILANG'
                                                    ? 'Mis. tidak ditemukan saat pengecekan akhir semester; sudah dicari di ruang lain.'
                                                    : 'Mis. sudah diservis vendor, mesin terbakar dan tidak bisa diperbaiki.'
                                            }
                                        />
                                        <InputError
                                            message={errors.explanation}
                                        />
                                    </label>
                                </section>

                                <section className="space-y-3 rounded-xl border p-4">
                                    <div>
                                        <h2 className="text-base font-semibold">
                                            Lampiran (opsional)
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            Foto kondisi barang atau surat
                                            pendukung, paling banyak {maxFiles}{' '}
                                            file (foto atau PDF, maks. 5 MB).
                                        </p>
                                    </div>
                                    {attachments.length > 0 && (
                                        <ul className="space-y-2">
                                            {attachments.map((item, index) => (
                                                <li
                                                    key={`${item.name}-${index}`}
                                                    className="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm"
                                                >
                                                    <span className="flex min-w-0 items-center gap-2">
                                                        <FileText className="size-4 shrink-0 text-muted-foreground" />
                                                        <span className="truncate">
                                                            {item.name}
                                                        </span>
                                                    </span>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Hapus lampiran ${item.name}`}
                                                        onClick={() =>
                                                            setAttachments(
                                                                (current) =>
                                                                    current.filter(
                                                                        (
                                                                            _,
                                                                            i,
                                                                        ) =>
                                                                            i !==
                                                                            index,
                                                                    ),
                                                            )
                                                        }
                                                    >
                                                        <X />
                                                    </Button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    <input
                                        ref={fileInput}
                                        type="file"
                                        accept="image/*,application/pdf"
                                        multiple
                                        className="hidden"
                                        onChange={(event) =>
                                            void addFiles(event.target.files)
                                        }
                                    />
                                    {attachments.length < maxFiles && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={preparing}
                                            onClick={() =>
                                                fileInput.current?.click()
                                            }
                                        >
                                            <Paperclip />
                                            {preparing
                                                ? 'Mengolah…'
                                                : 'Tambah lampiran'}
                                        </Button>
                                    )}
                                    <InputError
                                        message={
                                            fileError ??
                                            fieldErrors.files ??
                                            fieldErrors['files.0'] ??
                                            fieldErrors['files.1'] ??
                                            fieldErrors['files.2']
                                        }
                                    />
                                </section>

                                <section className="space-y-3 rounded-xl border p-4">
                                    <div>
                                        <h2 className="text-base font-semibold">
                                            Barang
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            Satu pengajuan untuk barang satu
                                            lembaga, paling banyak {maxItems}{' '}
                                            barang.
                                            {broken &&
                                                ' Alasan Rusak berat hanya untuk jumlah yang berkondisi Rusak berat.'}
                                        </p>
                                    </div>
                                    <InputError message={errors.items} />
                                    {lines.length > 0 && (
                                        <ul className="divide-y rounded-lg border">
                                            {lines.map((line, index) => {
                                                const prefix = `items.${index}`;
                                                const lineError =
                                                    fieldErrors[
                                                        `${prefix}.asset_id`
                                                    ] ??
                                                    fieldErrors[
                                                        `${prefix}.qty_good`
                                                    ] ??
                                                    fieldErrors[
                                                        `${prefix}.qty_minor`
                                                    ] ??
                                                    fieldErrors[
                                                        `${prefix}.qty_major`
                                                    ];

                                                return (
                                                    <li
                                                        key={line.id}
                                                        className="space-y-2 p-3"
                                                    >
                                                        <input
                                                            type="hidden"
                                                            name={`items[${index}][asset_id]`}
                                                            value={line.id}
                                                        />
                                                        <div className="flex items-start justify-between gap-3">
                                                            <div className="min-w-0">
                                                                <p className="font-mono text-xs text-muted-foreground">
                                                                    <AssetCode
                                                                        code={
                                                                            line.code
                                                                        }
                                                                    />
                                                                </p>
                                                                <p className="font-medium break-words">
                                                                    {line.name}
                                                                </p>
                                                                <p className="text-xs break-words text-muted-foreground">
                                                                    {
                                                                        line.location
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {line.unit_value ===
                                                                    null
                                                                        ? 'tanpa nilai'
                                                                        : `${formatRupiah(line.unit_value)}/buah`}
                                                                </p>
                                                            </div>
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label={`Keluarkan ${line.code}`}
                                                                onClick={() =>
                                                                    setLines(
                                                                        (
                                                                            current,
                                                                        ) =>
                                                                            current.filter(
                                                                                (
                                                                                    item,
                                                                                ) =>
                                                                                    item.id !==
                                                                                    line.id,
                                                                            ),
                                                                    )
                                                                }
                                                            >
                                                                <X />
                                                            </Button>
                                                        </div>
                                                        {line.tracking ===
                                                        'KOLEKTIF' ? (
                                                            <div className="grid grid-cols-3 gap-2">
                                                                {(
                                                                    [
                                                                        [
                                                                            'good',
                                                                            'qty_good',
                                                                            'Baik',
                                                                        ],
                                                                        [
                                                                            'minor',
                                                                            'qty_minor',
                                                                            'Rusak ringan',
                                                                        ],
                                                                        [
                                                                            'major',
                                                                            'qty_major',
                                                                            'Rusak berat',
                                                                        ],
                                                                    ] as const
                                                                ).map(
                                                                    ([
                                                                        key,
                                                                        name,
                                                                        label,
                                                                    ]) => (
                                                                        <label
                                                                            key={
                                                                                key
                                                                            }
                                                                            className="grid min-w-0 gap-1 text-xs text-muted-foreground"
                                                                        >
                                                                            {
                                                                                label
                                                                            }{' '}
                                                                            (maks.{' '}
                                                                            {formatNumber(
                                                                                line
                                                                                    .free[
                                                                                    key
                                                                                ],
                                                                            )}
                                                                            )
                                                                            <Input
                                                                                type="number"
                                                                                inputMode="numeric"
                                                                                name={`items[${index}][${name}]`}
                                                                                min={
                                                                                    0
                                                                                }
                                                                                max={
                                                                                    line
                                                                                        .free[
                                                                                        key
                                                                                    ]
                                                                                }
                                                                                value={
                                                                                    line[
                                                                                        key
                                                                                    ]
                                                                                }
                                                                                disabled={
                                                                                    broken &&
                                                                                    key !==
                                                                                        'major'
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    update(
                                                                                        line.id,
                                                                                        key,
                                                                                        Number(
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                        ),
                                                                                    )
                                                                                }
                                                                            />
                                                                        </label>
                                                                    ),
                                                                )}
                                                            </div>
                                                        ) : (
                                                            <p className="text-sm text-muted-foreground">
                                                                Per unit —
                                                                seluruh barang
                                                                dihapuskan.
                                                            </p>
                                                        )}
                                                        {line.tracking ===
                                                            'KOLEKTIF' &&
                                                            line.total -
                                                                quantityOf(
                                                                    line,
                                                                ) ===
                                                                1 && (
                                                                <p className="text-xs text-destructive">
                                                                    Sisa 1 buah
                                                                    tidak boleh;
                                                                    hapuskan
                                                                    seluruhnya
                                                                    atau sisakan
                                                                    minimal 2.
                                                                </p>
                                                            )}
                                                        <InputError
                                                            message={lineError}
                                                        />
                                                    </li>
                                                );
                                            })}
                                        </ul>
                                    )}
                                    {lines.length < maxItems && (
                                        <RemoteSearch<Candidate>
                                            label="Tambah barang"
                                            placeholder="Ketik kode atau nama barang…"
                                            url={searchUrl}
                                            read={readAssets}
                                            keyOf={(item) => item.id}
                                            filter={(item) =>
                                                !lines.some(
                                                    (line) =>
                                                        line.id === item.id,
                                                ) &&
                                                (organization === null ||
                                                    item.organization_id ===
                                                        organization)
                                            }
                                            render={(item) => (
                                                <>
                                                    <span className="font-medium break-words">
                                                        {item.name}
                                                    </span>
                                                    <span className="text-xs break-words text-muted-foreground">
                                                        {item.code} ·{' '}
                                                        {item.location}
                                                    </span>
                                                </>
                                            )}
                                            onChoose={(item) =>
                                                setLines((current) => [
                                                    ...current,
                                                    toLine(item, reason),
                                                ])
                                            }
                                            emptyText="Tidak ada barang aktif yang cocok."
                                        />
                                    )}
                                </section>

                                <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                                    <div className="min-w-0 text-sm">
                                        <p className="font-medium">
                                            Total nilai {formatRupiah(total)}
                                        </p>
                                        <p
                                            className={cn(
                                                'text-xs',
                                                escalates
                                                    ? 'text-amber-700 dark:text-amber-300'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {escalates
                                                ? `Di atas batas ${formatRupiah(limit)}: perlu persetujuan Yayasan sesudah lembaga.`
                                                : 'Cukup disetujui pimpinan lembaga.'}
                                        </p>
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing || !ready || preparing
                                        }
                                    >
                                        {processing
                                            ? 'Mengirim…'
                                            : 'Kirim pengajuan'}
                                    </Button>
                                </section>
                            </>
                        );
                    }}
                </Form>
            </div>
        </>
    );
}
