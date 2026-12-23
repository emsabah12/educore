import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Camera, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { AssetCode } from '@/components/inventory/asset';
import type { Option } from '@/components/inventory/asset';
import { formatNumber } from '@/components/inventory/format';
import { RemoteSearch } from '@/components/inventory/loan';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PhotoError, prepareReportPhoto } from '@/lib/photo';
import { cn } from '@/lib/utils';

type Candidate = {
    id: string;
    code: string;
    name: string;
    tracking: string;
    location: string;
    available: number;
    /** Kondisi per unit (hanya dari barang terpilih lewat alamat). */
    condition?: string | null;
    on_loan?: boolean;
};

type Props = {
    asset: Candidate | null;
    canSearch: boolean;
    severities: Option[];
    maxPhotos: number;
    maxPhotoMb: number;
    back: string;
};

type Photo = { file: File; url: string };

const textareaClass =
    'min-h-28 w-full rounded-md border border-input bg-transparent px-3.5 py-2.5 text-base outline-none transition-colors placeholder:text-muted-foreground hover:border-foreground/60 focus-visible:border-primary focus-visible:ring-1 focus-visible:ring-primary md:text-sm';

const searchUrl = (term: string) =>
    `/lapor-kerusakan/calon-barang?q=${encodeURIComponent(term)}`;
const readAssets = (json: unknown): Candidate[] =>
    (json as { assets?: Candidate[] }).assets ?? [];

/**
 * Form lapor kerusakan (PRD-013 §10.1, §10.4, IV-6a): pilih barang (lembaga penempatan; atau sudah terpilih dari
 * detail aset / halaman cek QR), tingkat, jumlah (kolektif), uraian, 1–3 foto. Foto diperkecil di peramban dulu
 * (hemat kuota, membuang lokasi GPS) lalu dikirim bersama isian lain.
 */
export default function MyDamageReportCreate({
    asset: preselected,
    canSearch,
    severities,
    maxPhotos,
    maxPhotoMb,
    back,
}: Props) {
    const [asset, setAsset] = useState<Candidate | null>(preselected);
    const [severity, setSeverity] = useState('');
    const [description, setDescription] = useState('');
    const [photos, setPhotos] = useState<Photo[]>([]);
    const [photoError, setPhotoError] = useState<string | null>(null);
    const [preparing, setPreparing] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);
    const photosRef = useRef<Photo[]>([]);
    photosRef.current = photos;

    // Lepas alamat pratinjau foto saat halaman ditinggalkan.
    useEffect(
        () => () =>
            photosRef.current.forEach((p) => URL.revokeObjectURL(p.url)),
        [],
    );

    const addPhotos = async (files: FileList | null) => {
        if (!files || files.length === 0) {
            return;
        }

        setPhotoError(null);
        setPreparing(true);
        const room = maxPhotos - photos.length;
        const picked = Array.from(files).slice(0, Math.max(0, room));

        if (files.length > room) {
            setPhotoError(`Paling banyak ${maxPhotos} foto.`);
        }

        const prepared: Photo[] = [];

        for (const file of picked) {
            try {
                const result = await prepareReportPhoto(file);

                if (result.size > maxPhotoMb * 1024 * 1024) {
                    setPhotoError(`Foto maksimal ${maxPhotoMb} MB.`);
                    continue;
                }

                prepared.push({
                    file: result,
                    url: URL.createObjectURL(result),
                });
            } catch (error) {
                setPhotoError(
                    error instanceof PhotoError
                        ? error.message
                        : 'Foto gagal diolah. Coba foto lain.',
                );
            }
        }

        setPhotos((current) => [...current, ...prepared]);
        setPreparing(false);

        if (fileInput.current) {
            fileInput.current.value = '';
        }
    };

    const removePhoto = (index: number) =>
        setPhotos((current) => {
            URL.revokeObjectURL(current[index].url);

            return current.filter((_, i) => i !== index);
        });

    const unitMinor =
        asset?.tracking === 'UNIT' && asset.condition === 'RUSAK_RINGAN';
    const blocked =
        asset !== null &&
        (asset.on_loan === true ||
            (asset.tracking === 'KOLEKTIF' && asset.available < 1));
    const length = description.trim().length;
    const ready =
        asset !== null &&
        !blocked &&
        severity !== '' &&
        length >= 10 &&
        photos.length > 0 &&
        !preparing;

    return (
        <>
            <Head title="Lapor kerusakan" />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Link
                    href={back}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali
                </Link>

                <Heading
                    title="Lapor kerusakan"
                    description="Kondisi barang baru berubah sesudah petugas sarpras mengecek dan menerima laporan Anda."
                />

                <Form
                    action="/lapor-kerusakan"
                    method="post"
                    errorBag="report"
                    transform={(data) => ({
                        ...data,
                        photos: photos.map((photo) => photo.file),
                    })}
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => {
                        const fieldErrors = errors as Record<
                            string,
                            string | undefined
                        >;
                        const photoServerError =
                            fieldErrors.photos ??
                            fieldErrors['photos.0'] ??
                            fieldErrors['photos.1'] ??
                            fieldErrors['photos.2'];

                        return (
                            <>
                                <section className="space-y-3 rounded-xl border p-4">
                                    <h2 className="text-base font-semibold">
                                        Barang
                                    </h2>
                                    {asset ? (
                                        <div className="flex items-start justify-between gap-3 rounded-lg border bg-muted/30 p-3">
                                            <div className="min-w-0">
                                                <p className="font-mono text-xs text-muted-foreground">
                                                    <AssetCode
                                                        code={asset.code}
                                                    />
                                                </p>
                                                <p className="font-medium break-words">
                                                    {asset.name}
                                                </p>
                                                <p className="text-sm break-words text-muted-foreground">
                                                    {asset.location}
                                                </p>
                                            </div>
                                            {canSearch && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => {
                                                        setAsset(null);
                                                        setSeverity('');
                                                    }}
                                                >
                                                    Ganti
                                                </Button>
                                            )}
                                        </div>
                                    ) : (
                                        <RemoteSearch<Candidate>
                                            label="Cari barang"
                                            placeholder="Ketik kode atau nama barang…"
                                            url={searchUrl}
                                            read={readAssets}
                                            keyOf={(item) => item.id}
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
                                            onChoose={(item) => {
                                                setAsset(item);
                                                setSeverity('');
                                            }}
                                            emptyText="Tidak ada barang lembaga Anda yang cocok."
                                        />
                                    )}
                                    <input
                                        type="hidden"
                                        name="asset_id"
                                        value={asset?.id ?? ''}
                                    />
                                    <InputError message={errors.asset_id} />
                                    {asset?.on_loan && (
                                        <p className="text-sm text-destructive">
                                            Barang ini sedang dipinjam.
                                            Kerusakannya dicatat petugas saat
                                            barang dikembalikan.
                                        </p>
                                    )}
                                    {asset?.tracking === 'KOLEKTIF' &&
                                        asset.available < 1 && (
                                            <p className="text-sm text-destructive">
                                                Tidak ada lagi barang ini yang
                                                berkondisi Baik.
                                            </p>
                                        )}
                                </section>

                                <section className="space-y-4 rounded-xl border p-4">
                                    <h2 className="text-base font-semibold">
                                        Kerusakan
                                    </h2>
                                    <div
                                        role="radiogroup"
                                        aria-label="Tingkat kerusakan"
                                        className="grid gap-2 sm:grid-cols-2"
                                    >
                                        {severities.map((option) => {
                                            const disabled =
                                                unitMinor &&
                                                option.value === 'RUSAK_RINGAN';

                                            return (
                                                <label
                                                    key={option.value}
                                                    className={cn(
                                                        'flex min-h-12 cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm',
                                                        severity ===
                                                            option.value &&
                                                            'border-primary bg-primary/5',
                                                        disabled &&
                                                            'cursor-not-allowed opacity-50',
                                                    )}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="severity"
                                                        value={option.value}
                                                        className="mt-0.5 accent-primary"
                                                        checked={
                                                            severity ===
                                                            option.value
                                                        }
                                                        disabled={disabled}
                                                        onChange={() =>
                                                            setSeverity(
                                                                option.value,
                                                            )
                                                        }
                                                    />
                                                    <span>
                                                        <span className="block font-medium">
                                                            {option.label}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {option.value ===
                                                            'RUSAK_RINGAN'
                                                                ? 'Masih bisa dipakai, perlu diperbaiki.'
                                                                : 'Tidak bisa dipakai.'}
                                                        </span>
                                                    </span>
                                                </label>
                                            );
                                        })}
                                    </div>
                                    {unitMinor && (
                                        <p className="text-xs text-muted-foreground">
                                            Barang ini sudah tercatat rusak
                                            ringan; laporkan bila kini rusak
                                            berat.
                                        </p>
                                    )}
                                    <InputError message={errors.severity} />

                                    {asset?.tracking === 'KOLEKTIF' && (
                                        <label className="grid gap-1.5 text-sm font-medium sm:max-w-xs">
                                            Jumlah yang rusak
                                            <Input
                                                type="number"
                                                name="quantity"
                                                inputMode="numeric"
                                                min={1}
                                                max={Math.max(
                                                    1,
                                                    asset.available,
                                                )}
                                                defaultValue={1}
                                                required
                                            />
                                            <span className="text-xs font-normal text-muted-foreground">
                                                Paling banyak{' '}
                                                {formatNumber(asset.available)}{' '}
                                                buah (yang masih Baik dan tidak
                                                dipinjam).
                                            </span>
                                            <InputError
                                                message={errors.quantity}
                                            />
                                        </label>
                                    )}

                                    <label className="grid gap-1.5 text-sm font-medium">
                                        Uraian kerusakan
                                        <textarea
                                            name="description"
                                            className={textareaClass}
                                            maxLength={500}
                                            required
                                            value={description}
                                            onChange={(event) =>
                                                setDescription(
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Mis. layar proyektor bergaris sejak Senin, kabel daya terkelupas."
                                        />
                                        <span
                                            className={cn(
                                                'text-xs font-normal',
                                                length > 0 && length < 10
                                                    ? 'text-destructive'
                                                    : 'text-muted-foreground',
                                            )}
                                        >
                                            {length}/500 karakter, minimal 10
                                        </span>
                                        <InputError
                                            message={errors.description}
                                        />
                                    </label>
                                </section>

                                <section className="space-y-3 rounded-xl border p-4">
                                    <div>
                                        <h2 className="text-base font-semibold">
                                            Foto
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            1–{maxPhotos} foto bagian yang
                                            rusak. Bisa langsung dari kamera HP.
                                        </p>
                                    </div>
                                    {photos.length > 0 && (
                                        <ul className="grid grid-cols-3 gap-2 sm:max-w-md">
                                            {photos.map((photo, index) => (
                                                <li
                                                    key={photo.url}
                                                    className="relative aspect-square overflow-hidden rounded-lg border bg-muted"
                                                >
                                                    <img
                                                        src={photo.url}
                                                        alt={`Foto ${index + 1}`}
                                                        className="size-full object-cover"
                                                    />
                                                    <button
                                                        type="button"
                                                        aria-label={`Hapus foto ${index + 1}`}
                                                        onClick={() =>
                                                            removePhoto(index)
                                                        }
                                                        className="absolute top-1 right-1 flex size-8 items-center justify-center rounded-full bg-background/90 shadow"
                                                    >
                                                        <X className="size-4" />
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    <input
                                        ref={fileInput}
                                        type="file"
                                        accept="image/*"
                                        multiple
                                        className="hidden"
                                        onChange={(event) =>
                                            void addPhotos(event.target.files)
                                        }
                                    />
                                    {photos.length < maxPhotos && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={preparing}
                                            onClick={() =>
                                                fileInput.current?.click()
                                            }
                                        >
                                            <Camera />
                                            {preparing
                                                ? 'Mengolah foto…'
                                                : photos.length === 0
                                                  ? 'Ambil / pilih foto'
                                                  : 'Tambah foto'}
                                        </Button>
                                    )}
                                    <InputError
                                        message={photoError ?? photoServerError}
                                    />
                                </section>

                                <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                                    <p className="text-sm text-muted-foreground">
                                        {ready
                                            ? 'Siap dikirim ke petugas sarpras.'
                                            : 'Lengkapi barang, tingkat, uraian, dan foto.'}
                                    </p>
                                    <Button
                                        type="submit"
                                        disabled={processing || !ready}
                                    >
                                        {processing
                                            ? 'Mengirim…'
                                            : 'Kirim laporan'}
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
