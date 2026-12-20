import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Trash2 } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { formatNumber } from '@/components/inventory/format';
import { RemoteSearch } from '@/components/inventory/loan';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type Lendable = {
    id: string;
    code: string;
    name: string;
    tracking: 'UNIT' | 'KOLEKTIF';
    available: number;
    location: string;
    organization_id: string;
};

type Person = { membership_id: string; name: string; detail: string };

type Props = {
    /** `lend` = petugas catat langsung; `request` = PIC mengajukan barang ruangannya (IV-5b). */
    mode: 'lend' | 'request';
    owners: Option[];
    owner: string | null;
    preselected: Lendable[];
    skipped: number;
    today: string;
    backdateDays: number;
    maxDays: number;
    maxItems: number;
};

type Line = Lendable & { quantity: string };

const shiftDays = (date: string, days: number): string => {
    const value = new Date(`${date}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
};

// Pembaca hasil pencarian (stabil di luar komponen, lihat RemoteSearch).
const readPeople = (json: unknown): Person[] =>
    (json as { candidates?: Person[] }).candidates ?? [];
const readAssets = (json: unknown): Lendable[] =>
    (json as { assets?: Lendable[] }).assets ?? [];

/**
 * Catat peminjaman langsung (PRD-013 §9.2 butir 1–2, IV-5a): barang langsung berstatus Dipinjam. Hanya barang Aktif
 * kondisi Baik yang bisa dipilih; kolektif dipinjam per jumlah (OD-IV-25). Server memeriksa ulang semuanya.
 * Mode `request` (IV-5b, OD-IV-26): PIC mengajukan barang di ruangannya; tanpa tanggal serah (diisi saat diserahkan),
 * satu lembaga pemilik per pengajuan (mengikuti barang pertama).
 */
export default function InventoryLoanCreate({
    mode,
    owners,
    owner,
    preselected,
    skipped,
    today,
    backdateDays,
    maxDays,
    maxItems,
}: Props) {
    const [ownerId, setOwnerId] = useState(owner ?? owners[0]?.value ?? '');
    const [kind, setKind] = useState<'PEGAWAI' | 'SISWA'>('PEGAWAI');
    const [borrower, setBorrower] = useState<Person | null>(null);
    const [responsible, setResponsible] = useState<Person | null>(null);
    const [loanedOn, setLoanedOn] = useState(today);
    const [lines, setLines] = useState<Line[]>(() =>
        preselected.map((asset) => ({
            ...asset,
            quantity: asset.tracking === 'UNIT' ? '1' : '',
        })),
    );

    const addAsset = (asset: Lendable) =>
        setLines((current) =>
            current.some((line) => line.id === asset.id) ||
            current.length >= maxItems
                ? current
                : [
                      ...current,
                      {
                          ...asset,
                          quantity: asset.tracking === 'UNIT' ? '1' : '',
                      },
                  ],
        );
    const isRequest = mode === 'request';
    // Mode ajukan: lembaga pemilik mengikuti barang pertama yang dipilih.
    const requestOwner = lines[0]?.organization_id ?? null;
    const ready =
        borrower !== null &&
        (kind === 'PEGAWAI' || responsible !== null) &&
        lines.length > 0;

    return (
        <>
            <Head title={isRequest ? 'Ajukan pinjam' : 'Catat peminjaman'} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/peminjaman"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke peminjaman
                </Link>

                <Heading
                    title={isRequest ? 'Ajukan pinjam' : 'Catat peminjaman'}
                    description={
                        isRequest
                            ? 'Ajukan peminjaman barang di ruangan yang Anda pegang. Petugas sarpras menyerahkan atau menolak pengajuan ini.'
                            : 'Barang langsung berstatus Dipinjam saat disimpan. Hanya barang aktif dalam kondisi Baik yang bisa dipinjam.'
                    }
                />

                {skipped > 0 && (
                    <p className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm dark:border-amber-900 dark:bg-amber-950/40">
                        {formatNumber(skipped)} barang terpilih tidak bisa
                        dipinjam (sedang dipinjam, tidak Baik, atau di luar
                        cakupan Anda) dan dilewati.
                    </p>
                )}

                <Form
                    action={
                        isRequest
                            ? '/sarpras/peminjaman/ajukan'
                            : '/sarpras/peminjaman'
                    }
                    method="post"
                    errorBag="loan"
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
                                        Peminjam
                                    </h2>
                                    <input
                                        type="hidden"
                                        name="borrower_kind"
                                        value={kind}
                                    />
                                    <input
                                        type="hidden"
                                        name="borrower_id"
                                        value={borrower?.membership_id ?? ''}
                                    />
                                    <input
                                        type="hidden"
                                        name="responsible_id"
                                        value={
                                            kind === 'SISWA'
                                                ? (responsible?.membership_id ??
                                                  '')
                                                : ''
                                        }
                                    />
                                    <div
                                        role="radiogroup"
                                        aria-label="Jenis peminjam"
                                        className="inline-flex rounded-lg border p-1"
                                    >
                                        {(
                                            [
                                                ['PEGAWAI', 'Pegawai'],
                                                ['SISWA', 'Siswa/santri'],
                                            ] as const
                                        ).map(([value, label]) => (
                                            <button
                                                key={value}
                                                type="button"
                                                role="radio"
                                                aria-checked={kind === value}
                                                onClick={() => {
                                                    setKind(value);
                                                    setBorrower(null);
                                                }}
                                                className={cn(
                                                    'min-h-9 rounded-md px-3 text-sm font-medium',
                                                    kind === value
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'text-muted-foreground hover:bg-muted',
                                                )}
                                            >
                                                {label}
                                            </button>
                                        ))}
                                    </div>

                                    <PersonField
                                        label={
                                            kind === 'PEGAWAI'
                                                ? 'Pegawai peminjam'
                                                : 'Siswa/santri peminjam'
                                        }
                                        chosen={borrower}
                                        onChoose={setBorrower}
                                        jenis={kind}
                                        error={
                                            errors.borrower_id ??
                                            errors.borrower_kind
                                        }
                                    />

                                    {kind === 'SISWA' && (
                                        <PersonField
                                            label="Pegawai penanggung jawab"
                                            hint="Wajib untuk peminjam siswa/santri, mis. pembina kegiatan. Pengingat terlambat dikirim ke pegawai ini."
                                            chosen={responsible}
                                            onChoose={setResponsible}
                                            jenis="PEGAWAI"
                                            error={errors.responsible_id}
                                        />
                                    )}

                                    <div className="grid gap-4 sm:grid-cols-3">
                                        <label className="grid content-start gap-1.5 text-sm font-medium sm:col-span-3">
                                            Untuk kegiatan
                                            <Input
                                                name="purpose"
                                                minLength={5}
                                                maxLength={200}
                                                placeholder="mis. Lomba debat antarkelas"
                                                required
                                            />
                                            <InputError
                                                message={errors.purpose}
                                            />
                                        </label>
                                        {!isRequest && (
                                            <label className="grid content-start gap-1.5 text-sm font-medium">
                                                Tanggal serah
                                                <Input
                                                    type="date"
                                                    name="loaned_on"
                                                    value={loanedOn}
                                                    onChange={(event) =>
                                                        setLoanedOn(
                                                            event.target.value,
                                                        )
                                                    }
                                                    min={shiftDays(
                                                        today,
                                                        -backdateDays,
                                                    )}
                                                    max={today}
                                                    required
                                                />
                                                <InputError
                                                    message={errors.loaned_on}
                                                />
                                            </label>
                                        )}
                                        <label className="grid content-start gap-1.5 text-sm font-medium">
                                            {isRequest
                                                ? 'Rencana batas kembali'
                                                : 'Batas kembali'}
                                            <Input
                                                type="date"
                                                name="due_on"
                                                defaultValue={shiftDays(
                                                    today,
                                                    7,
                                                )}
                                                min={
                                                    isRequest ? today : loanedOn
                                                }
                                                max={shiftDays(
                                                    isRequest
                                                        ? today
                                                        : loanedOn || today,
                                                    maxDays,
                                                )}
                                                required
                                            />
                                            <span className="text-xs font-normal text-muted-foreground">
                                                Paling lama {maxDays} hari.
                                            </span>
                                            <InputError
                                                message={errors.due_on}
                                            />
                                        </label>
                                    </div>
                                </section>

                                <section className="space-y-4 rounded-xl border p-5">
                                    <div className="flex flex-wrap items-end justify-between gap-3">
                                        <h2 className="text-base font-semibold">
                                            Barang ({lines.length})
                                        </h2>
                                        {!isRequest && (
                                            <label className="grid gap-1.5 text-sm font-medium sm:w-72">
                                                Lembaga pemilik
                                                <select
                                                    name="organization_id"
                                                    value={ownerId}
                                                    onChange={(event) => {
                                                        setOwnerId(
                                                            event.target.value,
                                                        );
                                                        setLines([]);
                                                    }}
                                                    className={selectClass}
                                                >
                                                    {owners.map((item) => (
                                                        <option
                                                            key={item.value}
                                                            value={item.value}
                                                        >
                                                            {item.label}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                        )}
                                    </div>
                                    {isRequest && (
                                        <p className="text-xs text-muted-foreground">
                                            Hanya barang di ruangan yang Anda
                                            pegang (PIC), satu lembaga pemilik
                                            per pengajuan.
                                        </p>
                                    )}
                                    <InputError
                                        message={
                                            errors.organization_id ??
                                            errors.items
                                        }
                                    />

                                    {lines.length < maxItems && (
                                        <RemoteSearch<Lendable>
                                            label="Cari barang"
                                            placeholder="Ketik kode atau nama barang"
                                            minLength={1}
                                            url={(term) =>
                                                isRequest
                                                    ? `/sarpras/peminjaman/calon-barang?${new URLSearchParams({ mode: 'pic', q: term })}`
                                                    : ownerId === ''
                                                      ? null
                                                      : `/sarpras/peminjaman/calon-barang?${new URLSearchParams({ lembaga: ownerId, q: term })}`
                                            }
                                            read={readAssets}
                                            filter={
                                                isRequest && requestOwner
                                                    ? (asset) =>
                                                          asset.organization_id ===
                                                          requestOwner
                                                    : undefined
                                            }
                                            keyOf={(asset) => asset.id}
                                            onChoose={addAsset}
                                            emptyText="Tidak ada barang yang bisa dipinjam dengan kata itu."
                                            render={(asset) => (
                                                <>
                                                    <span className="font-medium">
                                                        {asset.name}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {asset.code} ·{' '}
                                                        {asset.location}
                                                        {asset.tracking ===
                                                            'KOLEKTIF' &&
                                                            ` · tersedia ${formatNumber(asset.available)}`}
                                                    </span>
                                                </>
                                            )}
                                        />
                                    )}

                                    {lines.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            Belum ada barang. Cari lalu pilih
                                            barang di atas.
                                        </p>
                                    ) : (
                                        <ol className="divide-y rounded-lg border">
                                            {lines.map((line, index) => (
                                                <li
                                                    key={line.id}
                                                    className="grid gap-3 p-4 sm:grid-cols-[1fr_9rem_auto] sm:items-center"
                                                >
                                                    <input
                                                        type="hidden"
                                                        name={`items[${index}][asset_id]`}
                                                        value={line.id}
                                                    />
                                                    <div className="min-w-0">
                                                        <p className="font-medium break-words">
                                                            {line.name}
                                                        </p>
                                                        <p className="text-xs break-words text-muted-foreground">
                                                            {line.code} ·{' '}
                                                            {line.location}
                                                        </p>
                                                        <InputError
                                                            message={
                                                                fieldErrors[
                                                                    `items.${index}.asset_id`
                                                                ]
                                                            }
                                                        />
                                                    </div>
                                                    {line.tracking ===
                                                    'UNIT' ? (
                                                        <>
                                                            <input
                                                                type="hidden"
                                                                name={`items[${index}][quantity]`}
                                                                value="1"
                                                            />
                                                            <span className="text-sm text-muted-foreground">
                                                                1 unit
                                                            </span>
                                                        </>
                                                    ) : (
                                                        <label className="grid gap-1 text-xs text-muted-foreground">
                                                            Jumlah (tersedia{' '}
                                                            {formatNumber(
                                                                line.available,
                                                            )}
                                                            )
                                                            <Input
                                                                type="number"
                                                                inputMode="numeric"
                                                                min={1}
                                                                max={
                                                                    line.available
                                                                }
                                                                name={`items[${index}][quantity]`}
                                                                value={
                                                                    line.quantity
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    setLines(
                                                                        (
                                                                            current,
                                                                        ) =>
                                                                            current.map(
                                                                                (
                                                                                    item,
                                                                                ) =>
                                                                                    item.id ===
                                                                                    line.id
                                                                                        ? {
                                                                                              ...item,
                                                                                              quantity:
                                                                                                  event
                                                                                                      .target
                                                                                                      .value,
                                                                                          }
                                                                                        : item,
                                                                            ),
                                                                    )
                                                                }
                                                                required
                                                            />
                                                            <InputError
                                                                message={
                                                                    fieldErrors[
                                                                        `items.${index}.quantity`
                                                                    ]
                                                                }
                                                            />
                                                        </label>
                                                    )}
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            setLines(
                                                                (current) =>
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
                                                        <Trash2 />
                                                        Hapus
                                                    </Button>
                                                </li>
                                            ))}
                                        </ol>
                                    )}
                                </section>

                                <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                                    <div className="text-sm">
                                        <p>
                                            <span className="font-semibold">
                                                {formatNumber(lines.length)}
                                            </span>{' '}
                                            barang dipilih
                                        </p>
                                        <InputError message={errors.form} />
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={processing || !ready}
                                    >
                                        {isRequest
                                            ? 'Kirim pengajuan'
                                            : 'Simpan peminjaman'}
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

function PersonField({
    label,
    hint,
    chosen,
    onChoose,
    jenis,
    error,
}: {
    label: string;
    hint?: string;
    chosen: Person | null;
    onChoose: (person: Person | null) => void;
    jenis: 'PEGAWAI' | 'SISWA';
    error?: string;
}) {
    return (
        <div className="grid gap-1.5 sm:max-w-md">
            <span className="text-sm font-medium">{label}</span>
            {chosen ? (
                <div className="flex items-center justify-between gap-2 rounded-md border bg-muted/40 p-3">
                    <span className="min-w-0">
                        <span className="block font-medium break-words">
                            {chosen.name}
                        </span>
                        <span className="block text-xs break-words text-muted-foreground">
                            {chosen.detail}
                        </span>
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => onChoose(null)}
                    >
                        Ganti
                    </Button>
                </div>
            ) : (
                <RemoteSearch<Person>
                    label={label}
                    placeholder={
                        jenis === 'PEGAWAI'
                            ? 'Ketik minimal 2 huruf nama pegawai'
                            : 'Ketik nama, NISN, atau nomor induk'
                    }
                    url={(term) =>
                        `/sarpras/peminjaman/calon-peminjam?${new URLSearchParams({ jenis, q: term })}`
                    }
                    read={readPeople}
                    keyOf={(person) => person.membership_id}
                    onChoose={onChoose}
                    emptyText={
                        jenis === 'PEGAWAI'
                            ? 'Tidak ada pegawai aktif dengan nama itu.'
                            : 'Tidak ada siswa/santri aktif yang cocok.'
                    }
                    render={(person) => (
                        <>
                            <span className="font-medium">{person.name}</span>
                            <span className="text-xs text-muted-foreground">
                                {person.detail}
                            </span>
                        </>
                    )}
                />
            )}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}
