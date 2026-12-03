import { Form, Head, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { Empty } from '@/components/dormitory/facility-forms';
import type {
    SanctionLevel,
    ViolationOptions,
    ViolationRecord,
    ViolationType,
} from '@/components/dormitory/violation-forms';
import {
    PointsBadge,
    ViolationCancelButton,
    ViolationRecordDialog,
    ViolationSummary,
} from '@/components/dormitory/violation-forms';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Tab = 'catatan' | 'rekap' | 'pengaturan';

type Props = {
    tab: Tab;
    owners: { value: string; label: string }[];
    owner: string | null;
    canRecord: boolean;
    catalogs: Record<string, ViolationType[]>;
    options: ViolationOptions;
    records?: {
        data: (ViolationRecord & { can_cancel: boolean })[];
        total: number;
        page: number;
        last_page: number;
    };
    recap?: {
        years: string[];
        year: string | null;
        levels: SanctionLevel[];
        rows: {
            membership_id: string;
            name: string;
            room: string | null;
            points: number;
            count: number;
            sanction: string | null;
        }[];
    };
    settings?: {
        types: ViolationType[];
        levels: SanctionLevel[];
        canManage: boolean;
    };
};

/**
 * Pelanggaran & poin asrama (PRD-010 DM-11): Catatan, Rekap poin per tahun ajaran, Pengaturan katalog & batas
 * sanksi per lembaga pemilik asrama.
 */
export default function Violations(props: Props) {
    const [adding, setAdding] = useState(false);
    const go = (params: {
        tab?: Tab;
        lembaga?: string | null;
        tahun?: string;
        halaman?: number;
    }) =>
        router.get(
            '/asrama/pelanggaran',
            {
                tab: params.tab ?? props.tab,
                lembaga:
                    (params.lembaga === undefined
                        ? props.owner
                        : params.lembaga) ?? undefined,
                tahun: params.tahun,
                halaman: params.halaman,
            },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Pelanggaran asrama" />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Pelanggaran asrama"
                        description="Catatan pelanggaran santri berpoin. Poin dijumlah per tahun ajaran; batas sanksi hanya memberi tanda."
                    />
                    {props.canRecord && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            Catat pelanggaran
                        </Button>
                    )}
                </div>

                <PageTabs
                    label="Bagian pelanggaran"
                    tabs={[
                        { value: 'catatan', label: 'Catatan' },
                        { value: 'rekap', label: 'Rekap poin' },
                        { value: 'pengaturan', label: 'Pengaturan' },
                    ]}
                    value={props.tab}
                    onChange={(tab) => go({ tab, halaman: 1 })}
                />

                {props.owners.length > 1 && (
                    <div className="grid gap-1.5 sm:max-w-sm">
                        <Label htmlFor="lembaga">Lembaga pemilik asrama</Label>
                        <select
                            id="lembaga"
                            className={selectClass}
                            value={props.owner ?? ''}
                            onChange={(event) =>
                                go({
                                    lembaga: event.target.value || null,
                                    halaman: 1,
                                })
                            }
                        >
                            {props.tab === 'catatan' && (
                                <option value="">Semua lembaga</option>
                            )}
                            {props.owners.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                )}

                {props.owners.length === 0 && (
                    <Empty>Belum ada asrama dalam cakupan Anda.</Empty>
                )}

                {props.tab === 'catatan' && props.records && (
                    <Records records={props.records} go={go} />
                )}
                {props.tab === 'rekap' && props.recap && (
                    <Recap recap={props.recap} go={go} />
                )}
                {props.tab === 'pengaturan' &&
                    props.settings &&
                    props.owner && (
                        <Settings
                            owner={props.owner}
                            settings={props.settings}
                            options={props.options}
                        />
                    )}
            </div>

            {props.canRecord && (
                <ViolationRecordDialog
                    open={adding}
                    onOpenChange={setAdding}
                    options={props.options}
                    catalogs={props.catalogs}
                />
            )}
        </>
    );
}

function Records({
    records,
    go,
}: {
    records: NonNullable<Props['records']>;
    go: (params: { halaman?: number }) => void;
}) {
    if (records.data.length === 0) {
        return <Empty>Belum ada catatan pelanggaran.</Empty>;
    }

    return (
        <>
            <ul className="divide-y rounded-xl border">
                {records.data.map((row) => (
                    <li key={row.id} className="space-y-2 p-3">
                        <div>
                            <p className="font-medium">{row.name}</p>
                            <p className="text-xs text-muted-foreground">
                                {row.dormitory} · kamar {row.room}
                            </p>
                        </div>
                        <ViolationSummary row={row} />
                        {row.can_cancel && <ViolationCancelButton row={row} />}
                    </li>
                ))}
            </ul>
            {records.last_page > 1 && (
                <div className="flex items-center justify-between text-sm">
                    <span className="text-muted-foreground">
                        Halaman {records.page} dari {records.last_page} ·{' '}
                        {records.total} catatan
                    </span>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={records.page <= 1}
                            onClick={() => go({ halaman: records.page - 1 })}
                        >
                            Sebelumnya
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={records.page >= records.last_page}
                            onClick={() => go({ halaman: records.page + 1 })}
                        >
                            Berikutnya
                        </Button>
                    </div>
                </div>
            )}
        </>
    );
}

function Recap({
    recap,
    go,
}: {
    recap: NonNullable<Props['recap']>;
    go: (params: { tahun?: string }) => void;
}) {
    return (
        <div className="space-y-3">
            {recap.years.length > 0 && (
                <div className="grid gap-1.5 sm:max-w-xs">
                    <Label htmlFor="tahun">Tahun ajaran</Label>
                    <select
                        id="tahun"
                        className={selectClass}
                        value={recap.year ?? ''}
                        onChange={(event) => go({ tahun: event.target.value })}
                    >
                        {recap.years.map((year) => (
                            <option key={year} value={year}>
                                {year}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            {recap.levels.length > 0 && (
                <p className="text-sm text-muted-foreground">
                    Batas sanksi:{' '}
                    {recap.levels
                        .map((level) => `≥ ${level.min_points} ${level.name}`)
                        .join(' · ')}
                </p>
            )}
            {recap.year === null ? (
                <Empty>
                    Kalender lembaga ini belum punya tahun ajaran. Atur di
                    Kalender akademik.
                </Empty>
            ) : recap.rows.length === 0 ? (
                <Empty>Belum ada santri dengan poin di tahun ajaran ini.</Empty>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {recap.rows.map((row) => (
                        <li
                            key={row.membership_id}
                            className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                        >
                            <span>
                                <span className="font-medium">{row.name}</span>
                                <span className="block text-xs text-muted-foreground">
                                    {row.room
                                        ? `Kamar ${row.room}`
                                        : 'Tidak sedang di asrama'}{' '}
                                    · {row.count} catatan
                                </span>
                            </span>
                            <PointsBadge
                                points={row.points}
                                sanction={row.sanction}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function Settings({
    owner,
    settings,
    options,
}: {
    owner: string;
    settings: NonNullable<Props['settings']>;
    options: ViolationOptions;
}) {
    const [editing, setEditing] = useState<ViolationType | 'new' | null>(null);
    const [addingLevel, setAddingLevel] = useState(false);
    const base = `/asrama/pelanggaran/lembaga/${owner}`;

    return (
        <div className="space-y-4">
            <section className="space-y-3 rounded-xl border p-4 text-sm">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="font-semibold">Jenis pelanggaran</h2>
                        <p className="text-xs text-muted-foreground">
                            Berlaku untuk semua asrama milik lembaga ini. Ubah
                            poin tidak mengubah catatan yang sudah ada.
                        </p>
                    </div>
                    {settings.canManage && (
                        <div className="flex flex-wrap gap-2">
                            {settings.types.length === 0 && (
                                <ConfirmAction
                                    trigger={
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                        >
                                            Isi contoh
                                        </Button>
                                    }
                                    title="Isi contoh jenis pelanggaran?"
                                    description="Menambahkan 7 jenis pelanggaran umum (ringan, sedang, berat) dengan poin contoh. Semuanya bisa diubah atau dinonaktifkan."
                                    action={`${base}/jenis/contoh`}
                                    confirmLabel="Isi contoh"
                                    errorBag="violation-samples"
                                />
                            )}
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setEditing('new')}
                            >
                                <Plus />
                                Tambah jenis
                            </Button>
                        </div>
                    )}
                </div>
                {settings.types.length === 0 ? (
                    <p className="text-muted-foreground">
                        Katalog masih kosong. Pelanggaran belum bisa dicatat.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {settings.types.map((type) => (
                            <li
                                key={type.id}
                                className="flex items-start justify-between gap-2 px-3 py-2"
                            >
                                <span className="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                                    <span
                                        className={
                                            type.is_active
                                                ? 'font-medium'
                                                : 'font-medium text-muted-foreground'
                                        }
                                    >
                                        {type.name}
                                    </span>
                                    <Badge variant="outline">
                                        {type.category_label}
                                    </Badge>
                                    <Badge variant="secondary">
                                        {type.points} poin
                                    </Badge>
                                    {!type.is_active && (
                                        <Badge variant="outline">
                                            Nonaktif
                                        </Badge>
                                    )}
                                </span>
                                {settings.canManage && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        className="shrink-0"
                                        aria-label={`Ubah ${type.name}`}
                                        onClick={() => setEditing(type)}
                                    >
                                        <Pencil />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section className="space-y-3 rounded-xl border p-4 text-sm">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="font-semibold">Batas sanksi</h2>
                        <p className="text-xs text-muted-foreground">
                            Tanda pada santri yang total poinnya mencapai batas
                            (maks. {options.maxLevels}). Tidak ada tindakan
                            otomatis.
                        </p>
                    </div>
                    {settings.canManage &&
                        settings.levels.length < options.maxLevels && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setAddingLevel(true)}
                            >
                                <Plus />
                                Tambah batas
                            </Button>
                        )}
                </div>
                {settings.levels.length === 0 ? (
                    <p className="text-muted-foreground">
                        Belum ada batas sanksi.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {settings.levels.map((level) => (
                            <li
                                key={level.id}
                                className="flex items-center justify-between gap-2 px-3 py-2"
                            >
                                <span>
                                    <span className="font-medium">
                                        ≥ {level.min_points} poin
                                    </span>{' '}
                                    → {level.name}
                                </span>
                                {settings.canManage && (
                                    <ConfirmAction
                                        trigger={
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                aria-label={`Hapus batas ${level.name}`}
                                            >
                                                <Trash2 />
                                            </Button>
                                        }
                                        title={`Hapus batas "${level.name}"?`}
                                        description="Tanda sanksi santri dihitung ulang dari batas yang tersisa."
                                        action={`${base}/sanksi/${level.id}`}
                                        method="delete"
                                        confirmLabel="Hapus batas"
                                        destructive
                                        errorBag={`sanction-${level.id}`}
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            {editing && (
                <FormDialog
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                    title={
                        editing === 'new'
                            ? 'Tambah jenis pelanggaran'
                            : 'Ubah jenis pelanggaran'
                    }
                >
                    <Form
                        action={
                            editing === 'new'
                                ? `${base}/jenis`
                                : `${base}/jenis/${editing.id}`
                        }
                        method={editing === 'new' ? 'post' : 'patch'}
                        errorBag="violation-type"
                        onSuccess={() => setEditing(null)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="type-name">Nama</Label>
                                    <Input
                                        id="type-name"
                                        name="name"
                                        maxLength={options.nameMax}
                                        defaultValue={
                                            editing === 'new'
                                                ? ''
                                                : editing.name
                                        }
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="grid gap-2">
                                        <Label htmlFor="type-category">
                                            Kategori
                                        </Label>
                                        <select
                                            id="type-category"
                                            name="category"
                                            className={selectClass}
                                            defaultValue={
                                                editing === 'new'
                                                    ? 'RINGAN'
                                                    : editing.category
                                            }
                                        >
                                            {options.categories.map((c) => (
                                                <option
                                                    key={c.value}
                                                    value={c.value}
                                                >
                                                    {c.label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.category} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="type-points">
                                            Poin
                                        </Label>
                                        <Input
                                            id="type-points"
                                            name="points"
                                            type="number"
                                            inputMode="numeric"
                                            min={1}
                                            max={100}
                                            defaultValue={
                                                editing === 'new'
                                                    ? 5
                                                    : editing.points
                                            }
                                            required
                                        />
                                        <InputError message={errors.points} />
                                    </div>
                                </div>
                                {editing !== 'new' && (
                                    <label className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            name="is_active"
                                            value="1"
                                            className="size-4 accent-primary"
                                            defaultChecked={editing.is_active}
                                        />
                                        Aktif (bisa dipilih saat mencatat)
                                    </label>
                                )}
                                <InputError message={errors.form} />
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </>
                        )}
                    </Form>
                </FormDialog>
            )}

            <FormDialog
                open={addingLevel}
                onOpenChange={setAddingLevel}
                title="Tambah batas sanksi"
                description="Contoh: 25 poin → Teguran, 50 poin → Panggil orang tua."
            >
                <Form
                    action={`${base}/sanksi`}
                    method="post"
                    errorBag="sanction-new"
                    resetOnSuccess
                    onSuccess={() => setAddingLevel(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid grid-cols-[7rem_1fr] gap-3">
                                <div className="grid gap-2">
                                    <Label htmlFor="level-min">
                                        Poin minimal
                                    </Label>
                                    <Input
                                        id="level-min"
                                        name="min_points"
                                        type="number"
                                        inputMode="numeric"
                                        min={1}
                                        max={1000}
                                        required
                                    />
                                    <InputError message={errors.min_points} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="level-name">Sanksi</Label>
                                    <Input
                                        id="level-name"
                                        name="name"
                                        maxLength={options.levelNameMax}
                                        placeholder="mis. Panggil orang tua"
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>
                            </div>
                            <InputError message={errors.form} />
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Menyimpan…' : 'Simpan batas'}
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>
        </div>
    );
}
