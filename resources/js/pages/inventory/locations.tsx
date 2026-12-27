import { Form, Head, Link, router } from '@inertiajs/react';
import {
    BedDouble,
    Link2,
    Printer,
    Building2,
    ChevronDown,
    ChevronRight,
    DoorOpen,
    FileUp,
    Layers,
    LoaderCircle,
    MoveRight,
    Pencil,
    Plus,
    Search,
    Trash2,
    UserRound,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useMemo, useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Level = 'GEDUNG' | 'LANTAI' | 'RUANGAN';

type Pic = {
    id: string;
    membership_id: string;
    name: string;
    start_on: string;
    end_on: string | null;
    note: string | null;
    employee_active: boolean;
};

type LocationNode = {
    id: string;
    parent_id: string | null;
    level: Level;
    level_label: string;
    code: string;
    name: string;
    room_type: string | null;
    room_type_label: string | null;
    is_active: boolean;
    children: number;
    pic: Pic | null;
    pic_history: Pic[];
    /** Kamar asrama tertaut (PRD-013 IV-10 §14.2). */
    dormitory_room: {
        id: string;
        label: string;
        active: boolean;
        unified: boolean;
    } | null;
    dormitory_building: boolean;
    /** IV-10b: pemeriksaan kamar terakhir. */
    last_check: {
        id: string;
        checked_on: string;
        checker: string | null;
        missing_units: number;
    } | null;
};

type Option = { value: string; label: string };

type Props = {
    filters: { lembaga: string | null; status: string; lokasi: string | null };
    owners: Option[];
    canManage: boolean;
    nodes: LocationNode[];
    moveTargets: Option[];
    roomTypes: Option[];
    today: string;
    noteMax: number;
    /** IV-10: jumlah asrama milik lembaga terpilih (tombol Asrama) & kamar asrama yang bisa ditautkan. */
    dormitoryCount: number;
    dormitoryRoomOptions: Option[];
};

const BASE_URL = '/sarpras/lokasi';
const LEVEL_ICON = { GEDUNG: Building2, LANTAI: Layers, RUANGAN: DoorOpen };

/** Tanggal "2026-12-12" → "12 Des 2026". */
function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);
    const months = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'Mei',
        'Jun',
        'Jul',
        'Agu',
        'Sep',
        'Okt',
        'Nov',
        'Des',
    ];

    return `${day} ${months[(month ?? 1) - 1]} ${year}`;
}

/**
 * Pengaturan → Lokasi & PIC ruangan (PRD-013 §5.2–§5.3): pohon Gedung → Lantai → Ruangan milik satu lembaga, panel
 * lokasi terpilih (data, PIC, aksi). Semua tambah/ubah lewat pop-up; server memeriksa ulang semua aturan.
 */
export default function InventoryLocations(props: Props) {
    const { filters, owners, canManage, nodes } = props;
    const [selectedId, setSelectedId] = useState<string | null>(filters.lokasi);
    const [addingBuilding, setAddingBuilding] = useState(false);
    const byId = useMemo(
        () => new Map(nodes.map((node) => [node.id, node])),
        [nodes],
    );
    const childrenOf = useMemo(() => {
        const map = new Map<string | null, LocationNode[]>();

        for (const node of nodes) {
            const key = node.parent_id;
            map.set(key, [...(map.get(key) ?? []), node]);
        }

        return map;
    }, [nodes]);
    const selected = selectedId ? (byId.get(selectedId) ?? null) : null;

    useEffect(() => setSelectedId(filters.lokasi), [filters.lokasi]);

    const visit = (params: Record<string, string | null>) => {
        const query = Object.fromEntries(
            Object.entries({
                lembaga: filters.lembaga,
                status: filters.status === 'semua' ? 'semua' : null,
                lokasi: selectedId,
                ...params,
            }).filter(([, value]) => value !== null && value !== ''),
        );
        router.get(BASE_URL, query, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const select = (id: string) => {
        setSelectedId(id);

        // Di HP panel lokasi ada di bawah pohon: gulir ke sana supaya pilihan terlihat.
        if (window.matchMedia('(max-width: 767px)').matches) {
            window.setTimeout(
                () =>
                    document.getElementById('location-detail')?.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start',
                    }),
                50,
            );
        }

        router.get(
            BASE_URL,
            Object.fromEntries(
                Object.entries({
                    lembaga: filters.lembaga,
                    status: filters.status === 'semua' ? 'semua' : null,
                    lokasi: id,
                }).filter(([, value]) => value !== null),
            ),
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['filters', 'moveTargets'],
            },
        );
    };

    const path = (node: LocationNode): string => {
        const names: string[] = [];
        let current: LocationNode | undefined = node;

        while (current) {
            names.unshift(current.name);
            current = current.parent_id
                ? byId.get(current.parent_id)
                : undefined;
        }

        return names.join(' › ');
    };

    return (
        <>
            <Head title="Lokasi & PIC ruangan" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Lokasi & PIC ruangan"
                        description="Pohon lokasi fisik: gedung, lantai, ruangan. Jenis ruang adalah keterangan ruangan, bukan tingkat."
                    />
                    {canManage && filters.lembaga && (
                        <div className="flex flex-wrap gap-2">
                            {props.dormitoryCount > 0 && (
                                // IV-10 (§14.2–§14.3): buat lokasi dari asrama & pindahkan inventaris kamar.
                                <Button asChild variant="outline">
                                    <Link href="/sarpras/asrama">
                                        <BedDouble />
                                        Dari asrama
                                    </Link>
                                </Button>
                            )}
                            {/* IV-15 (§19): impor lokasi & PIC dari Excel. */}
                            <Button asChild variant="outline">
                                <Link
                                    href={`/sarpras/lokasi/impor?lembaga=${filters.lembaga}`}
                                >
                                    <FileUp />
                                    Impor lokasi
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                onClick={() => setAddingBuilding(true)}
                            >
                                <Plus />
                                Tambah gedung
                            </Button>
                        </div>
                    )}
                </div>

                {owners.length === 0 ? (
                    <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                        Tidak ada lembaga yang bisa Anda lihat lokasinya.
                    </p>
                ) : (
                    <>
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="grid min-w-56 gap-1.5">
                                <Label htmlFor="owner">Lembaga pemilik</Label>
                                <select
                                    id="owner"
                                    className={selectClass}
                                    value={filters.lembaga ?? ''}
                                    onChange={(event) =>
                                        visit({
                                            lembaga: event.target.value,
                                            lokasi: null,
                                        })
                                    }
                                >
                                    {owners.map((owner) => (
                                        <option
                                            key={owner.value}
                                            value={owner.value}
                                        >
                                            {owner.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <label className="flex min-h-10 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="size-4 accent-primary"
                                    checked={filters.status === 'semua'}
                                    onChange={(event) =>
                                        visit({
                                            status: event.target.checked
                                                ? 'semua'
                                                : null,
                                        })
                                    }
                                />
                                Tampilkan yang nonaktif
                            </label>
                        </div>

                        <div className="flex flex-wrap items-start gap-4">
                            <section
                                aria-label="Pohon lokasi"
                                className="min-w-0 flex-[1_1_24rem] rounded-xl border p-3"
                            >
                                {nodes.length === 0 ? (
                                    <p className="p-2 text-sm text-muted-foreground">
                                        Belum ada lokasi.{' '}
                                        {canManage
                                            ? 'Mulai dengan Tambah gedung.'
                                            : ''}
                                    </p>
                                ) : (
                                    <Tree
                                        nodes={childrenOf.get(null) ?? []}
                                        childrenOf={childrenOf}
                                        selectedId={selectedId}
                                        onSelect={select}
                                        depth={0}
                                    />
                                )}
                            </section>

                            <section
                                id="location-detail"
                                aria-label="Lokasi terpilih"
                                className="min-w-0 flex-[999_1_28rem] rounded-xl border p-5"
                            >
                                {selected ? (
                                    <Detail
                                        key={selected.id}
                                        node={selected}
                                        path={path(selected)}
                                        props={props}
                                    />
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        Pilih lokasi di pohon untuk melihat
                                        datanya
                                        {canManage
                                            ? ', menambah lokasi di bawahnya, atau menugaskan PIC ruangan.'
                                            : '.'}
                                    </p>
                                )}
                            </section>
                        </div>
                    </>
                )}
            </div>

            {filters.lembaga && (
                <LocationDialog
                    open={addingBuilding}
                    onClose={() => setAddingBuilding(false)}
                    title="Tambah gedung"
                    action={BASE_URL}
                    method="post"
                    errorBag="location"
                    hidden={{
                        organization_id: filters.lembaga,
                        level: 'GEDUNG',
                    }}
                    roomTypes={props.roomTypes}
                    showRoomType={false}
                />
            )}
        </>
    );
}

function Tree({
    nodes,
    childrenOf,
    selectedId,
    onSelect,
    depth,
}: {
    nodes: LocationNode[];
    childrenOf: Map<string | null, LocationNode[]>;
    selectedId: string | null;
    onSelect: (id: string) => void;
    depth: number;
}) {
    return (
        <ul className={depth === 0 ? 'space-y-0.5' : 'mt-0.5 space-y-0.5 pl-4'}>
            {nodes.map((node) => (
                <TreeItem
                    key={node.id}
                    node={node}
                    childrenOf={childrenOf}
                    selectedId={selectedId}
                    onSelect={onSelect}
                    depth={depth}
                />
            ))}
        </ul>
    );
}

function TreeItem({
    node,
    childrenOf,
    selectedId,
    onSelect,
    depth,
}: {
    node: LocationNode;
    childrenOf: Map<string | null, LocationNode[]>;
    selectedId: string | null;
    onSelect: (id: string) => void;
    depth: number;
}) {
    const [open, setOpen] = useState(true);
    const kids = childrenOf.get(node.id) ?? [];
    const Icon = LEVEL_ICON[node.level];
    const active = node.id === selectedId;

    return (
        <li>
            <div className="flex items-center gap-1">
                {kids.length > 0 ? (
                    <button
                        type="button"
                        aria-label={
                            open ? `Tutup ${node.name}` : `Buka ${node.name}`
                        }
                        aria-expanded={open}
                        onClick={() => setOpen(!open)}
                        className="grid size-8 shrink-0 place-items-center rounded-md text-muted-foreground hover:bg-muted"
                    >
                        {open ? (
                            <ChevronDown className="size-4" />
                        ) : (
                            <ChevronRight className="size-4" />
                        )}
                    </button>
                ) : (
                    <span className="size-8 shrink-0" />
                )}
                <button
                    type="button"
                    onClick={() => onSelect(node.id)}
                    aria-current={active ? 'true' : undefined}
                    className={
                        'flex min-h-10 min-w-0 flex-1 items-center gap-2 rounded-md px-2 text-left text-sm ' +
                        (active
                            ? 'bg-accent font-semibold text-accent-foreground'
                            : 'hover:bg-muted') +
                        (node.is_active ? '' : ' text-muted-foreground')
                    }
                >
                    <Icon className="size-4 shrink-0" aria-hidden="true" />
                    <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-0.5 py-1.5">
                        <span className="break-words">{node.name}</span>
                        {node.room_type_label && (
                            <Badge variant="secondary">
                                {node.room_type_label}
                            </Badge>
                        )}
                        {!node.is_active && (
                            <Badge variant="outline">Nonaktif</Badge>
                        )}
                        {node.level === 'RUANGAN' &&
                            !node.pic &&
                            node.is_active && (
                                <span className="text-xs font-normal text-muted-foreground">
                                    tanpa PIC
                                </span>
                            )}
                    </span>
                </button>
            </div>
            {open && kids.length > 0 && (
                <Tree
                    nodes={kids}
                    childrenOf={childrenOf}
                    selectedId={selectedId}
                    onSelect={onSelect}
                    depth={depth + 1}
                />
            )}
        </li>
    );
}

function Detail({
    node,
    path,
    props,
}: {
    node: LocationNode;
    path: string;
    props: Props;
}) {
    const { canManage, moveTargets, roomTypes, today, noteMax } = props;
    const [dialog, setDialog] = useState<
        null | 'floor' | 'room' | 'edit' | 'move' | 'pic' | 'dormitory'
    >(null);
    const url = `${BASE_URL}/${node.id}`;
    const deletable =
        node.children === 0 &&
        node.pic === null &&
        node.pic_history.length === 0;

    return (
        <div className="space-y-5">
            <div>
                <div className="flex flex-wrap items-center gap-1.5">
                    <Badge>{node.level_label}</Badge>
                    {node.room_type_label && (
                        <Badge variant="secondary">
                            Jenis: {node.room_type_label}
                        </Badge>
                    )}
                    <Badge variant={node.is_active ? 'secondary' : 'outline'}>
                        {node.is_active ? 'Aktif' : 'Nonaktif'}
                    </Badge>
                    {node.dormitory_building && (
                        <Badge variant="outline">Tertaut ke asrama</Badge>
                    )}
                </div>
                <h2 className="mt-2 text-xl font-semibold break-words">
                    {node.name}
                </h2>
                <p className="text-sm break-words text-muted-foreground">
                    {path} · kode <span className="font-mono">{node.code}</span>
                </p>
            </div>

            {canManage && (
                <div className="flex flex-wrap gap-2">
                    {node.level === 'GEDUNG' && node.is_active && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDialog('floor')}
                        >
                            <Plus />
                            Tambah lantai
                        </Button>
                    )}
                    {node.level !== 'RUANGAN' && node.is_active && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDialog('room')}
                        >
                            <Plus />
                            Tambah ruangan
                        </Button>
                    )}
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setDialog('edit')}
                    >
                        <Pencil />
                        Ubah
                    </Button>
                    {node.level !== 'GEDUNG' && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDialog('move')}
                        >
                            <MoveRight />
                            Pindahkan
                        </Button>
                    )}
                    {node.is_active ? (
                        <ConfirmAction
                            trigger={
                                <Button type="button" variant="outline">
                                    Nonaktifkan
                                </Button>
                            }
                            title={`Nonaktifkan ${node.name}?`}
                            description="Lokasi nonaktif tidak bisa dipilih untuk barang atau lokasi baru. Lokasi yang masih punya turunan aktif tidak bisa dinonaktifkan."
                            action={`${url}/nonaktifkan`}
                            confirmLabel="Ya, nonaktifkan"
                            errorBag={`status-${node.id}`}
                        />
                    ) : (
                        <ConfirmAction
                            trigger={
                                <Button type="button" variant="outline">
                                    Aktifkan kembali
                                </Button>
                            }
                            title={`Aktifkan kembali ${node.name}?`}
                            description="Lokasi ini bisa dipakai lagi. Induknya harus aktif."
                            action={`${url}/aktifkan`}
                            confirmLabel="Aktifkan"
                            destructive={false}
                            errorBag={`status-${node.id}`}
                        />
                    )}
                    {deletable && (
                        <ConfirmAction
                            trigger={
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="text-destructive"
                                >
                                    <Trash2 />
                                    Hapus
                                </Button>
                            }
                            title={`Hapus ${node.name}?`}
                            description="Hanya lokasi yang belum pernah dipakai yang bisa dihapus. Tindakan ini tidak bisa dibatalkan."
                            action={url}
                            method="delete"
                            confirmLabel="Ya, hapus"
                            errorBag={`delete-${node.id}`}
                        />
                    )}
                </div>
            )}

            {node.level === 'RUANGAN' && (
                // IV-9b: Kartu Inventaris Ruangan dibuka di tab baru (PRD-013 §13.5); IV-17b: format pemerintah (§21.4).
                <div className="flex flex-wrap gap-2">
                    <Button asChild variant="outline" className="w-fit">
                        <a
                            href={`/sarpras/laporan/kir/cetak?ruang[]=${node.id}&dari=lokasi`}
                            target="_blank"
                            rel="noopener"
                        >
                            <Printer />
                            Cetak kartu inventaris ruangan
                        </a>
                    </Button>
                    <Button asChild variant="outline" className="w-fit">
                        <a
                            href={`/sarpras/laporan/kir/cetak?ruang[]=${node.id}&dari=lokasi&format=pemerintah`}
                            target="_blank"
                            rel="noopener"
                        >
                            <Printer />
                            KIR format pemerintah
                        </a>
                    </Button>
                </div>
            )}

            {node.level === 'RUANGAN' &&
                (node.dormitory_room !== null ||
                    (canManage && node.room_type === 'KAMAR')) && (
                    <DormitoryRoomSection
                        node={node}
                        canManage={canManage}
                        onLink={() => setDialog('dormitory')}
                    />
                )}

            {node.level === 'RUANGAN' && (
                <PicSection
                    node={node}
                    canManage={canManage}
                    today={today}
                    onAssign={() => setDialog('pic')}
                />
            )}

            {node.level !== 'RUANGAN' && (
                <p className="text-sm text-muted-foreground">
                    {node.children === 0
                        ? 'Belum ada lokasi di bawahnya.'
                        : `${node.children} lokasi langsung di bawahnya.`}
                </p>
            )}

            <LocationDialog
                open={dialog === 'floor' || dialog === 'room'}
                onClose={() => setDialog(null)}
                title={
                    dialog === 'floor'
                        ? `Tambah lantai di ${node.name}`
                        : `Tambah ruangan di ${node.name}`
                }
                action={BASE_URL}
                method="post"
                errorBag="location"
                hidden={{
                    organization_id: props.filters.lembaga ?? '',
                    parent_id: node.id,
                    level: dialog === 'floor' ? 'LANTAI' : 'RUANGAN',
                }}
                roomTypes={roomTypes}
                showRoomType={dialog === 'room'}
            />
            <LocationDialog
                open={dialog === 'edit'}
                onClose={() => setDialog(null)}
                title={`Ubah ${node.level_label.toLowerCase()} ${node.name}`}
                description="Tingkat lokasi tidak bisa diubah."
                action={url}
                method="patch"
                errorBag="edit"
                roomTypes={roomTypes}
                showRoomType={node.level === 'RUANGAN'}
                defaults={{
                    code: node.code,
                    name: node.name,
                    room_type: node.room_type ?? '',
                }}
            />
            <DialogForm
                open={dialog === 'move'}
                onClose={() => setDialog(null)}
                title={`Pindahkan ${node.name}`}
                description="Hanya ke tempat lain di pohon lembaga yang sama. Kode harus tetap unik di tempat tujuan."
                action={`${url}/pindahkan`}
                errorBag="move"
                submitLabel="Pindahkan"
            >
                {(errors) => (
                    <div className="grid gap-1.5">
                        <Label htmlFor="move-target">Pindah ke</Label>
                        {moveTargets.length === 0 ? (
                            <p className="rounded-md bg-muted p-3 text-sm text-muted-foreground">
                                Tidak ada tempat tujuan lain yang aktif.
                            </p>
                        ) : (
                            <select
                                id="move-target"
                                name="parent_id"
                                className={selectClass}
                                required
                            >
                                {moveTargets.map((target) => (
                                    <option
                                        key={target.value}
                                        value={target.value}
                                    >
                                        {target.label}
                                    </option>
                                ))}
                            </select>
                        )}
                        <InputError message={errors.parent_id ?? errors.form} />
                    </div>
                )}
            </DialogForm>
            {node.level === 'RUANGAN' && node.dormitory_room === null && (
                <DialogForm
                    open={dialog === 'dormitory'}
                    onClose={() => setDialog(null)}
                    title={`Tautkan ${node.name} ke kamar asrama`}
                    description="Pilih kamar aktif di asrama milik lembaga ini yang belum tertaut ke ruangan lain."
                    action={`${url}/kamar-asrama`}
                    errorBag="dormitory-link"
                    submitLabel="Tautkan"
                >
                    {(errors) => (
                        <div className="grid gap-1.5">
                            <Label htmlFor="dormitory-room">Kamar asrama</Label>
                            {props.dormitoryRoomOptions.length === 0 ? (
                                <p className="rounded-md bg-muted p-3 text-sm text-muted-foreground">
                                    Tidak ada kamar asrama yang bisa ditautkan.
                                </p>
                            ) : (
                                <select
                                    id="dormitory-room"
                                    name="dormitory_room_id"
                                    className={selectClass}
                                    required
                                >
                                    {props.dormitoryRoomOptions.map(
                                        (option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            )}
                            <InputError
                                message={
                                    errors.dormitory_room_id ?? errors.form
                                }
                            />
                        </div>
                    )}
                </DialogForm>
            )}
            {node.level === 'RUANGAN' && (
                <PicDialog
                    open={dialog === 'pic'}
                    onClose={() => setDialog(null)}
                    node={node}
                    today={today}
                    noteMax={noteMax}
                />
            )}
        </div>
    );
}

/** Tautan ruangan Kamar asrama ↔ kamar di modul Asrama (PRD-013 IV-10 §14.2). */
function DormitoryRoomSection({
    node,
    canManage,
    onLink,
}: {
    node: LocationNode;
    canManage: boolean;
    onLink: () => void;
}) {
    const room = node.dormitory_room;

    return (
        <section className="space-y-2 rounded-lg border p-3 text-sm">
            <h3 className="font-semibold">Kamar asrama</h3>
            {room ? (
                <>
                    <p className="break-words">
                        Tertaut ke kamar {room.label}
                        {!room.active && (
                            <span className="text-muted-foreground">
                                {' '}
                                · Kamar asrama nonaktif
                            </span>
                        )}
                        {room.unified && (
                            <span className="text-muted-foreground">
                                {' '}
                                · inventaris disatukan
                            </span>
                        )}
                    </p>
                    <p className="text-muted-foreground">
                        {node.last_check ? (
                            <Link
                                href={`/sarpras/cek-kamar/${node.last_check.id}`}
                                className="text-primary hover:underline"
                            >
                                Terakhir dicek{' '}
                                {formatDate(node.last_check.checked_on)} oleh{' '}
                                {node.last_check.checker ?? '-'}
                                {node.last_check.missing_units > 0 &&
                                    ` · ${node.last_check.missing_units} tidak ditemukan`}
                            </Link>
                        ) : (
                            'Belum pernah dicek.'
                        )}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <Link href={`/sarpras/kamar-asrama/${room.id}`}>
                                <BedDouble />
                                Barang kamar asrama
                            </Link>
                        </Button>
                        {canManage && (
                            <ConfirmAction
                                trigger={
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                    >
                                        Lepas tautan
                                    </Button>
                                }
                                title={`Lepas tautan ${node.name}?`}
                                description="Ruangan tidak lagi terhubung ke kamar asrama. Ditolak bila inventaris asramanya sudah disatukan dan ruangan masih berisi barang."
                                action={`${BASE_URL}/${node.id}/lepas-kamar-asrama`}
                                confirmLabel="Lepas tautan"
                                errorBag={`dormitory-unlink-${node.id}`}
                            />
                        )}
                    </div>
                </>
            ) : (
                <>
                    <p className="text-muted-foreground">
                        Belum tertaut ke kamar asrama.
                    </p>
                    {canManage && node.is_active && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="w-fit"
                            onClick={onLink}
                        >
                            <Link2 />
                            Tautkan ke kamar asrama
                        </Button>
                    )}
                </>
            )}
        </section>
    );
}

function PicSection({
    node,
    canManage,
    today,
    onAssign,
}: {
    node: LocationNode;
    canManage: boolean;
    today: string;
    onAssign: () => void;
}) {
    return (
        <div className="space-y-3">
            <h3 className="text-base font-semibold">PIC ruangan</h3>
            {node.pic ? (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3">
                    <div className="flex min-w-0 items-center gap-3">
                        <div className="grid size-10 shrink-0 place-items-center rounded-md bg-accent text-accent-foreground">
                            <UserRound className="size-5" aria-hidden="true" />
                        </div>
                        <div className="min-w-0">
                            <p className="font-medium break-words">
                                {node.pic.name}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                PIC sejak {formatDate(node.pic.start_on)}
                                {node.pic.note ? ` · ${node.pic.note}` : ''}
                            </p>
                            {!node.pic.employee_active && (
                                <Badge variant="destructive" className="mt-1">
                                    Bukan pegawai aktif
                                </Badge>
                            )}
                        </div>
                    </div>
                    {canManage && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={onAssign}
                                disabled={!node.is_active}
                            >
                                Ganti PIC
                            </Button>
                            <ConfirmAction
                                trigger={
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                    >
                                        Akhiri
                                    </Button>
                                }
                                title={`Akhiri ${node.pic.name} sebagai PIC?`}
                                description="Ruangan ini tidak punya PIC sampai ada yang ditugaskan lagi. Riwayatnya tetap tersimpan."
                                action={`/sarpras/pic/${node.pic.id}/akhiri`}
                                confirmLabel="Akhiri"
                                errorBag={`end-pic-${node.pic.id}`}
                                hidden={{ date: today }}
                            />
                        </div>
                    )}
                </div>
            ) : (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-dashed p-3">
                    <p className="text-sm text-muted-foreground">
                        Ruangan ini belum punya PIC.
                    </p>
                    {canManage && node.is_active && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={onAssign}
                        >
                            <Plus />
                            Tugaskan PIC
                        </Button>
                    )}
                </div>
            )}
            <p className="text-xs text-muted-foreground">
                PIC melihat barang ruangan ini, melaporkan kerusakan, mengajukan
                peminjaman, dan membantu stok opname. Tidak perlu role khusus.
            </p>
            {node.pic_history.length > 0 && (
                <div>
                    <h4 className="mb-2 text-sm font-semibold">Riwayat PIC</h4>
                    <ul className="divide-y rounded-lg border text-sm">
                        {node.pic_history.map((pic) => (
                            <li
                                key={pic.id}
                                className="flex flex-wrap justify-between gap-2 px-3 py-2"
                            >
                                <span className="font-medium">{pic.name}</span>
                                <span className="text-muted-foreground">
                                    {formatDate(pic.start_on)} –{' '}
                                    {pic.end_on ? formatDate(pic.end_on) : ''}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}

type Candidate = { membership_id: string; name: string };

function PicDialog({
    open,
    onClose,
    node,
    today,
    noteMax,
}: {
    open: boolean;
    onClose: () => void;
    node: LocationNode;
    today: string;
    noteMax: number;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Candidate[] | null>(null);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [chosen, setChosen] = useState<Candidate | null>(null);

    useEffect(() => {
        const term = query.trim();

        if (term.length < 3) {
            setResults(null);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setLoading(true);
            setFailed(false);
            fetch(
                `${BASE_URL}/${node.id}/calon-pic?${new URLSearchParams({ q: term })}`,
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                },
            )
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(String(response.status));
                    }

                    return response.json() as Promise<{
                        candidates: Candidate[];
                    }>;
                })
                .then((data) => setResults(data.candidates))
                .catch((error: unknown) => {
                    if (
                        !(error instanceof DOMException) ||
                        error.name !== 'AbortError'
                    ) {
                        setFailed(true);
                        setResults(null);
                    }
                })
                .finally(() => setLoading(false));
        }, 300);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [query, node.id]);

    return (
        <DialogForm
            open={open}
            onClose={onClose}
            title={
                node.pic
                    ? `Ganti PIC ${node.name}`
                    : `Tugaskan PIC ${node.name}`
            }
            description={
                node.pic
                    ? `${node.pic.name} berhenti menjadi PIC pada tanggal mulai PIC baru.`
                    : 'Pegawai aktif yang bertanggung jawab atas barang di ruangan ini.'
            }
            action={`${BASE_URL}/${node.id}/pic`}
            errorBag="pic"
            submitLabel="Simpan PIC"
        >
            {(errors) => (
                <>
                    <input
                        type="hidden"
                        name="membership_id"
                        value={chosen?.membership_id ?? ''}
                    />
                    {chosen ? (
                        <div className="grid gap-1.5">
                            <Label>Pegawai</Label>
                            <div className="flex items-center justify-between gap-2 rounded-md border bg-muted/40 p-3">
                                <span className="font-medium break-words">
                                    {chosen.name}
                                </span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => setChosen(null)}
                                >
                                    Ganti
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <div className="grid gap-1.5">
                            <Label htmlFor="pic-q">Cari pegawai</Label>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    id="pic-q"
                                    type="search"
                                    className="pl-8"
                                    placeholder="Ketik minimal 3 huruf nama"
                                    value={query}
                                    maxLength={100}
                                    autoComplete="off"
                                    autoFocus
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                />
                                {loading && (
                                    <LoaderCircle className="absolute top-1/2 right-2.5 size-4 -translate-y-1/2 animate-spin text-muted-foreground" />
                                )}
                            </div>
                            {failed && (
                                <p className="text-sm text-destructive">
                                    Pencarian gagal. Periksa koneksi lalu coba
                                    lagi.
                                </p>
                            )}
                            {results !== null &&
                                (results.length === 0 ? (
                                    <p className="rounded-md bg-muted p-3 text-sm text-muted-foreground">
                                        Tidak ditemukan. Hanya pegawai aktif
                                        yang muncul.
                                    </p>
                                ) : (
                                    <ul className="max-h-60 divide-y overflow-y-auto rounded-md border">
                                        {results.map((candidate) => (
                                            <li key={candidate.membership_id}>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setChosen(candidate)
                                                    }
                                                    className="flex min-h-11 w-full items-center px-3 py-2 text-left text-sm font-medium hover:bg-muted"
                                                >
                                                    {candidate.name}
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                ))}
                        </div>
                    )}
                    <InputError message={errors.membership_id} />

                    <div className="grid gap-1.5">
                        <Label htmlFor="pic-date">Tanggal mulai</Label>
                        <Input
                            id="pic-date"
                            name="date"
                            type="date"
                            max={today}
                            defaultValue={today}
                            required
                        />
                        <InputError message={errors.date} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="pic-note">Keterangan (opsional)</Label>
                        <Input
                            id="pic-note"
                            name="note"
                            maxLength={noteMax}
                            placeholder="mis. Wali kelas 8A"
                        />
                        <InputError message={errors.note} />
                    </div>
                </>
            )}
        </DialogForm>
    );
}

function LocationDialog({
    open,
    onClose,
    title,
    description,
    action,
    method,
    errorBag,
    hidden,
    roomTypes,
    showRoomType,
    defaults,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: string;
    action: string;
    method: 'post' | 'patch';
    errorBag: string;
    hidden?: Record<string, string>;
    roomTypes: Option[];
    showRoomType: boolean;
    defaults?: { code: string; name: string; room_type: string };
}) {
    return (
        <DialogForm
            open={open}
            onClose={onClose}
            title={title}
            description={description}
            action={action}
            method={method}
            errorBag={errorBag}
            submitLabel={method === 'post' ? 'Tambah' : 'Simpan'}
            hidden={hidden}
        >
            {(errors) => (
                <>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`${errorBag}-name`}>Nama</Label>
                        <Input
                            id={`${errorBag}-name`}
                            name="name"
                            defaultValue={defaults?.name}
                            placeholder={
                                showRoomType ? 'mis. Kelas 8A' : 'mis. Gedung A'
                            }
                            maxLength={100}
                            required
                            autoFocus
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor={`${errorBag}-code`}>Kode</Label>
                        <Input
                            id={`${errorBag}-code`}
                            name="code"
                            defaultValue={defaults?.code}
                            placeholder={showRoomType ? 'mis. 8A' : 'mis. GA'}
                            maxLength={30}
                            className="uppercase"
                            required
                        />
                        <p className="text-xs text-muted-foreground">
                            Huruf, angka, dan tanda &quot;-&quot;; unik di
                            tempat yang sama.
                        </p>
                        <InputError message={errors.code} />
                    </div>
                    {showRoomType && (
                        <div className="grid gap-1.5">
                            <Label htmlFor={`${errorBag}-type`}>
                                Jenis ruang
                            </Label>
                            <select
                                id={`${errorBag}-type`}
                                name="room_type"
                                defaultValue={defaults?.room_type ?? ''}
                                className={selectClass}
                                required
                            >
                                <option value="" disabled>
                                    Pilih jenis ruang
                                </option>
                                {roomTypes.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.room_type} />
                        </div>
                    )}
                    <InputError
                        message={
                            errors.parent_id ??
                            errors.organization_id ??
                            errors.level ??
                            errors.form
                        }
                    />
                </>
            )}
        </DialogForm>
    );
}

function DialogForm({
    open,
    onClose,
    title,
    description,
    action,
    method = 'post',
    errorBag,
    submitLabel,
    hidden,
    children,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: string;
    action: string;
    method?: 'post' | 'patch';
    errorBag: string;
    submitLabel: string;
    hidden?: Record<string, string>;
    children: (errors: Record<string, string | undefined>) => ReactNode;
}) {
    return (
        <FormDialog
            open={open}
            onOpenChange={(value) => !value && onClose()}
            title={title}
            description={description}
        >
            <Form
                action={action}
                method={method}
                errorBag={errorBag}
                options={{ preserveScroll: true }}
                onSuccess={onClose}
                className="space-y-3"
            >
                {({ processing, errors }) => (
                    <>
                        {hidden &&
                            Object.entries(hidden).map(([name, value]) => (
                                <input
                                    key={name}
                                    type="hidden"
                                    name={name}
                                    value={value}
                                />
                            ))}
                        {children(errors as Record<string, string | undefined>)}
                        <div className="flex flex-wrap gap-2 pt-1">
                            <Button type="submit" disabled={processing}>
                                {submitLabel}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onClose}
                            >
                                Batal
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}
