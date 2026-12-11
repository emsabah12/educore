import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    FolderOpen,
    ImagePlus,
    LoaderCircle,
    RotateCcw,
    Upload,
    XCircle,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    PhotoError,
    isImageFile,
    preparePhoto,
    uploadPhoto,
} from '@/lib/photo';
import { cn } from '@/lib/utils';

type Person = {
    id: string;
    name: string;
    number: string | null;
    /** Nama file yang cocok (nomor induk / NISN / nomor induk pegawai). */
    keys: string[];
    hasPhoto: boolean;
};

type Props = {
    kind: 'siswa' | 'pegawai';
    title: string;
    keyLabel: string;
    backUrl: string;
    backLabel: string;
    organizations: { value: string; label: string }[];
    organizationId: string | null;
    people: Person[];
    /** Alamat simpan foto; `{id}` diganti id orang. */
    uploadUrl: string;
    maxFiles: number;
};

type Match =
    | { status: 'cocok' | 'ada-foto'; person: Person }
    | { status: 'tidak-cocok' | 'bukan-gambar' }
    | { status: 'dobel'; person: Person };

type Row = {
    key: string;
    file: File;
    match: Match;
    result?: { ok: true } | { ok: false; message: string };
};

const STATUS: Record<Match['status'], { label: string; tone: string }> = {
    cocok: { label: 'Cocok', tone: 'text-emerald-700 dark:text-emerald-300' },
    'ada-foto': {
        label: 'Sudah ada foto',
        tone: 'text-amber-700 dark:text-amber-300',
    },
    'tidak-cocok': { label: 'Tidak cocok', tone: 'text-muted-foreground' },
    'bukan-gambar': { label: 'Bukan gambar', tone: 'text-muted-foreground' },
    dobel: { label: 'Dobel', tone: 'text-muted-foreground' },
};

/** Nama file tanpa folder & ekstensi, huruf kecil, spasi di tepi dibuang. */
function fileKey(file: File): string {
    const base = file.name.split(/[\\/]/).pop() ?? file.name;

    return base
        .replace(/\.[^.]+$/, '')
        .trim()
        .toLowerCase();
}

/**
 * Unggah foto massal (PRD-012 KT-1 §3.2): nama file = nomor induk; dicocokkan di peramban, diolah (3:4,
 * 600 × 800) lalu dikirim satu per satu ke alamat simpan foto per orang — aturan & izin sama dengan unggah
 * satu foto, dan tidak ada permintaan panjang yang bisa kena batas waktu.
 */
export default function PhotoBulk({
    kind,
    title,
    keyLabel,
    backUrl,
    backLabel,
    organizations,
    organizationId,
    people,
    uploadUrl,
    maxFiles,
}: Props) {
    const filesInput = useRef<HTMLInputElement>(null);
    const folderInput = useRef<HTMLInputElement>(null);
    const [files, setFiles] = useState<File[]>([]);
    const [replace, setReplace] = useState(false);
    const [results, setResults] = useState<Record<string, Row['result']>>({});
    const [running, setRunning] = useState(false);
    const [notice, setNotice] = useState<string | null>(null);
    const stop = useRef(false);

    const index = useMemo(() => {
        const map = new Map<string, Person>();

        for (const person of people) {
            for (const key of person.keys) {
                map.set(key.trim().toLowerCase(), person);
            }
        }

        return map;
    }, [people]);

    const rows: Row[] = useMemo(() => {
        const used = new Set<string>();

        return files.map((file, position) => {
            const key = `${position}:${file.name}`;
            let match: Match;

            if (!isImageFile(file)) {
                match = { status: 'bukan-gambar' };
            } else {
                const person = index.get(fileKey(file));

                if (!person) {
                    match = { status: 'tidak-cocok' };
                } else if (used.has(person.id)) {
                    match = { status: 'dobel', person };
                } else {
                    used.add(person.id);
                    match = {
                        status: person.hasPhoto ? 'ada-foto' : 'cocok',
                        person,
                    };
                }
            }

            return { key, file, match, result: results[key] };
        });
    }, [files, index, results]);

    const toUpload = rows.filter(
        (row) =>
            (row.match.status === 'cocok' ||
                (replace && row.match.status === 'ada-foto')) &&
            !row.result?.ok,
    );
    // Baris yang sudah terunggah tidak dihitung lagi (setelah dimuat ulang tandanya jadi "sudah ada foto").
    const counts = rows.reduce<Record<string, number>>((acc, row) => {
        if (row.result?.ok) {
            return acc;
        }

        acc[row.match.status] = (acc[row.match.status] ?? 0) + 1;

        return acc;
    }, {});
    const done = rows.filter((row) => row.result?.ok).length;
    const failed = rows.filter((row) => row.result && !row.result.ok).length;

    // Peringatan bila halaman ditutup saat mengunggah.
    useEffect(() => {
        if (!running) {
            return;
        }

        const warn = (event: BeforeUnloadEvent) => {
            event.preventDefault();
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [running]);

    function pick(list: FileList | null) {
        if (!list || list.length === 0) {
            return;
        }

        const chosen = Array.from(list);
        setNotice(
            chosen.length > maxFiles
                ? `Hanya ${maxFiles} file pertama yang diproses. Unggah sisanya setelah ini selesai.`
                : null,
        );
        setFiles(chosen.slice(0, maxFiles));
        setResults({});
    }

    async function start() {
        setRunning(true);
        stop.current = false;
        const queue = [...toUpload];

        // Dua unggahan bersamaan: cukup cepat tanpa membebani server.
        const worker = async () => {
            while (queue.length > 0 && !stop.current) {
                const row = queue.shift();

                if (!row || !('person' in row.match)) {
                    continue;
                }

                let result: Row['result'];

                try {
                    const blob = await preparePhoto(row.file);
                    await uploadPhoto(
                        uploadUrl.replace('{id}', row.match.person.id),
                        blob,
                    );
                    result = { ok: true };
                } catch (exception) {
                    result = {
                        ok: false,
                        message:
                            exception instanceof PhotoError
                                ? exception.message
                                : 'Gagal diolah.',
                    };
                }

                setResults((current) => ({ ...current, [row.key]: result }));
            }
        };

        await Promise.all([worker(), worker()]);
        setRunning(false);
        // Muat ulang tanda "sudah ada foto" dari server.
        router.reload({ only: ['people'] });
    }

    const changeOrganization = (value: string) =>
        router.get(
            kind === 'siswa' ? '/siswa/foto-massal' : '/pegawai/foto-massal',
            { lembaga: value },
            { replace: true },
        );

    return (
        <>
            <Head title={title} />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <Link
                        href={backUrl}
                        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        {backLabel}
                    </Link>
                </div>

                <Heading
                    title={title}
                    description={`Beri nama setiap file foto dengan ${keyLabel}, mis. "${kind === 'siswa' ? '2025001' : 'P-001'}.jpg". Foto dipotong 3:4 dan diperkecil otomatis sebelum diunggah.`}
                />

                {organizations.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Belum ada lembaga yang foto {kind}-nya bisa Anda kelola
                        dari lembaga kerja ini.
                    </p>
                ) : (
                    <>
                        <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[minmax(14rem,20rem)_1fr] sm:items-end">
                            <div className="grid gap-1.5">
                                <Label htmlFor="photo-lembaga">Lembaga</Label>
                                <select
                                    id="photo-lembaga"
                                    className={selectClass}
                                    value={organizationId ?? ''}
                                    disabled={running}
                                    onChange={(event) =>
                                        changeOrganization(event.target.value)
                                    }
                                >
                                    {organizations.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {people.length} {kind} di lembaga ini ·{' '}
                                {people.filter((p) => p.hasPhoto).length} sudah
                                berfoto
                            </p>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <input
                                ref={filesInput}
                                type="file"
                                accept="image/*"
                                multiple
                                className="hidden"
                                onChange={(event) => {
                                    pick(event.target.files);
                                    event.target.value = '';
                                }}
                            />
                            <input
                                ref={folderInput}
                                type="file"
                                className="hidden"
                                // Pilih satu folder berisi foto (didukung Chrome/Edge/Firefox desktop).
                                {...{ webkitdirectory: '', directory: '' }}
                                onChange={(event) => {
                                    pick(event.target.files);
                                    event.target.value = '';
                                }}
                            />
                            <Button
                                type="button"
                                variant="outline"
                                disabled={running || people.length === 0}
                                onClick={() => filesInput.current?.click()}
                            >
                                <ImagePlus />
                                Pilih file foto
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={running || people.length === 0}
                                onClick={() => folderInput.current?.click()}
                            >
                                <FolderOpen />
                                Pilih folder
                            </Button>
                        </div>

                        {people.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                Belum ada {kind} aktif di lembaga ini.
                            </p>
                        )}
                        {notice && (
                            <p className="text-sm text-amber-700 dark:text-amber-300">
                                {notice}
                            </p>
                        )}

                        {rows.length > 0 && (
                            <section className="space-y-3 rounded-xl border p-4">
                                <div className="flex flex-wrap gap-1.5">
                                    {(Object.keys(STATUS) as Match['status'][])
                                        .filter((status) => counts[status])
                                        .map((status) => (
                                            <Badge
                                                key={status}
                                                variant="secondary"
                                            >
                                                {STATUS[status].label}:{' '}
                                                {counts[status]}
                                            </Badge>
                                        ))}
                                </div>

                                {(counts['ada-foto'] ?? 0) > 0 && (
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id="photo-replace"
                                            checked={replace}
                                            disabled={running}
                                            onCheckedChange={(value) =>
                                                setReplace(value === true)
                                            }
                                        />
                                        <Label htmlFor="photo-replace">
                                            Ganti foto yang sudah ada (
                                            {counts['ada-foto']})
                                        </Label>
                                    </div>
                                )}

                                {(running || done > 0 || failed > 0) && (
                                    <div className="space-y-1">
                                        <div className="h-2 overflow-hidden rounded-full bg-muted">
                                            <div
                                                className="h-full bg-primary transition-all"
                                                style={{
                                                    width: `${Math.round(((done + failed) / Math.max(1, done + failed + (running ? toUpload.length : 0))) * 100)}%`,
                                                }}
                                            />
                                        </div>
                                        <p className="text-sm text-muted-foreground">
                                            {done} berhasil
                                            {failed > 0 && ` · ${failed} gagal`}
                                            {running &&
                                                ' · mengunggah… jangan tutup halaman ini'}
                                        </p>
                                    </div>
                                )}

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        disabled={
                                            running || toUpload.length === 0
                                        }
                                        onClick={start}
                                    >
                                        {running ? (
                                            <LoaderCircle className="animate-spin" />
                                        ) : failed > 0 ? (
                                            <RotateCcw />
                                        ) : (
                                            <Upload />
                                        )}
                                        {running
                                            ? 'Mengunggah…'
                                            : failed > 0
                                              ? `Ulangi ${toUpload.length} foto`
                                              : toUpload.length === 0 &&
                                                  done > 0
                                                ? 'Selesai'
                                                : `Unggah ${toUpload.length} foto`}
                                    </Button>
                                    {running && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => {
                                                stop.current = true;
                                            }}
                                        >
                                            Hentikan
                                        </Button>
                                    )}
                                </div>

                                <ul className="divide-y rounded-lg border">
                                    {rows.map((row) => (
                                        <li
                                            key={row.key}
                                            className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-2 text-sm"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">
                                                    {row.file.name}
                                                </p>
                                                <p className="text-muted-foreground">
                                                    {'person' in row.match
                                                        ? `${row.match.person.name}${row.match.person.number ? ` · ${row.match.person.number}` : ''}`
                                                        : row.match.status ===
                                                            'tidak-cocok'
                                                          ? `Tidak ada ${kind} dengan ${keyLabel} "${fileKey(row.file)}" di lembaga ini`
                                                          : 'Pilih file JPG, PNG, atau WEBP'}
                                                </p>
                                                {row.result &&
                                                    !row.result.ok && (
                                                        <p className="text-destructive">
                                                            {row.result.message}
                                                        </p>
                                                    )}
                                            </div>
                                            <span
                                                className={cn(
                                                    'inline-flex shrink-0 items-center gap-1 font-medium',
                                                    row.result?.ok
                                                        ? 'text-emerald-700 dark:text-emerald-300'
                                                        : row.result
                                                          ? 'text-destructive'
                                                          : STATUS[
                                                                row.match.status
                                                            ].tone,
                                                )}
                                            >
                                                {row.result?.ok ? (
                                                    <>
                                                        <CheckCircle2 className="size-4" />
                                                        Terunggah
                                                    </>
                                                ) : row.result ? (
                                                    <>
                                                        <XCircle className="size-4" />
                                                        Gagal
                                                    </>
                                                ) : (
                                                    STATUS[row.match.status]
                                                        .label
                                                )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
