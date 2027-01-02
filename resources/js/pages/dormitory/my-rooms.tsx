import { Head, Link } from '@inertiajs/react';
import {
    ArrowRightLeft,
    ClipboardCheck,
    DoorOpen,
    ShieldAlert,
    TriangleAlert,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/dormitory/facility-forms';
import {
    HealthNotesDetails,
    type HealthNotes,
} from '@/components/dormitory/health-notes';
import type { OpenMutations } from '@/components/dormitory/mutation-forms';
import { MutationDialog } from '@/components/dormitory/mutation-forms';
import type {
    PermitOptions,
    PermitRow,
} from '@/components/dormitory/permit-forms';
import {
    PermitActions,
    PermitBadges,
    PermitDetails,
    PermitRequestDialog,
} from '@/components/dormitory/permit-forms';
import {
    inventoryDate,
    sarprasRoomUrl,
} from '@/components/dormitory/inventory-forms';
import type {
    ViolationOptions,
    ViolationType,
} from '@/components/dormitory/violation-forms';
import {
    PointsBadge,
    ViolationRecordDialog,
} from '@/components/dormitory/violation-forms';
import type {
    GuardianOption,
    ScheduleRow,
    VisitOptions,
    VisitRow,
} from '@/components/dormitory/visit-forms';
import {
    VisitEndButton,
    VisitRecordDialog,
    VisitSummary,
} from '@/components/dormitory/visit-forms';
import {
    PlacementStatusBadge,
    ResourceWarning,
    resourceText,
} from '@/components/dormitory/residents';
import type {
    Capacity,
    Occupancy,
    PlacementRow,
    SupervisorRow,
} from '@/components/dormitory/types';
import { occupancyText } from '@/components/dormitory/types';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Props = {
    rooms: MyRoom[];
    /** Izin terbuka per santri (keanggotaan), PRD-010 DM-9. */
    permits: Record<string, PermitRow>;
    /** Alergi & riwayat penyakit per santri (keanggotaan), hanya yang ada catatannya. */
    health: Record<string, HealthNotes>;
    permitOptions: PermitOptions;
    /** Kunjungan berlangsung per santri (keanggotaan), PRD-010 DM-10. */
    visits: Record<string, VisitRow>;
    /** Orang tua/wali tercatat per santri (keanggotaan). */
    guardians: Record<string, GuardianOption[]>;
    visitSchedules: Record<string, ScheduleRow[]>;
    visitScheduleOpen: Record<string, boolean | null>;
    visitOptions: VisitOptions;
    /** Poin pelanggaran tahun ajaran berjalan per santri (PRD-010 DM-11). */
    violationStandings: Record<
        string,
        { points: number; sanction: string | null; year: string | null }
    >;
    violationCatalogs: Record<string, ViolationType[]>;
    violationOptions: ViolationOptions;
    /** Ringkasan inventaris per kamar (PRD-010 DM-12); kamar tanpa barang tidak ada. */
    inventory: Record<
        string,
        {
            items: number;
            units: number;
            problem_units: number;
            last_checked_on: string | null;
            /** PRD-013 IV-10: barang kamar dikelola di Sarpras. */
            unified: boolean;
        }
    >;
};

type MyRoom = {
    dormitory_id: string;
    /** Lembaga pemilik asrama (katalog pelanggaran). */
    organization_id: string;
    room: {
        id: string;
        code: string;
        name: string | null;
        composition_label: string;
        building: { name: string; gender_label: string };
        dormitory: { name: string };
    };
    capacity: Capacity;
    occupancy: Occupancy;
    over_capacity: boolean;
    holders: PlacementRow[];
    supervisors: SupervisorRow[];
    openMutations: OpenMutations;
};

/**
 * Kamar saya (PRD-008 §17.3, OD-DM-09): kamar yang diawasi pengguna sebagai wali kamar, dengan daftar penghuni dan
 * rencananya, Ajukan mutasi (DM-4, ke asrama dengan pemilik yang sama), serta Absen & Rekap absen (DM-7).
 */
export default function MyRooms({
    rooms,
    permits,
    health,
    permitOptions,
    visits,
    guardians,
    visitSchedules,
    visitScheduleOpen,
    visitOptions,
    violationStandings,
    violationCatalogs,
    violationOptions,
    inventory,
}: Props) {
    const [violationFor, setViolationFor] = useState<{
        placement_id: string;
        organization_id: string;
        name: string;
        room: string;
    } | null>(null);
    const [visitFor, setVisitFor] = useState<{
        placement_id: string;
        name: string;
        room: string;
        dormitory_id: string;
        guardians: GuardianOption[];
    } | null>(null);
    const [moving, setMoving] = useState<PlacementRow | null>(null);
    const [permitFor, setPermitFor] = useState<{
        placement_id: string;
        name: string;
        room: string;
    } | null>(null);

    return (
        <>
            <Head title="Kamar saya" />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Heading
                    title="Kamar saya"
                    description="Kamar asrama yang Anda awasi sebagai wali kamar."
                />

                {rooms.map(
                    ({
                        dormitory_id: dormitoryId,
                        organization_id: organizationId,
                        room,
                        capacity,
                        occupancy,
                        over_capacity: overCapacity,
                        holders,
                        supervisors,
                        openMutations,
                    }) => {
                        const others = supervisors.filter(
                            (row) => row.employee_active,
                        );

                        return (
                            <section
                                key={room.id}
                                className="space-y-3 rounded-xl border p-4"
                            >
                                <div className="space-y-1">
                                    <h2 className="text-lg font-semibold">
                                        Kamar {room.code}
                                        {room.name && ` · ${room.name}`}
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        {room.building.name} (
                                        {room.building.gender_label}) ·{' '}
                                        {room.dormitory.name}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <Badge variant="secondary">
                                            {occupancyText(occupancy, capacity)}
                                        </Badge>
                                        <Badge variant="secondary">
                                            {room.composition_label}
                                        </Badge>
                                    </div>
                                    <div className="flex flex-wrap gap-2 pt-1">
                                        <Button size="sm" asChild>
                                            <Link
                                                href={`/asrama/kamar/${room.id}/absen`}
                                            >
                                                <ClipboardCheck />
                                                Absen
                                            </Link>
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                        >
                                            <Link
                                                href={`/kamar-saya/${room.id}/rekap-absen`}
                                            >
                                                Rekap absen
                                            </Link>
                                        </Button>
                                        {inventory[room.id] && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={
                                                        inventory[room.id]
                                                            .unified
                                                            ? sarprasRoomUrl(
                                                                  room.id,
                                                              )
                                                            : `/asrama/kamar/${room.id}/cek-inventaris`
                                                    }
                                                >
                                                    {inventory[room.id].unified
                                                        ? 'Barang kamar'
                                                        : 'Cek inventaris'}
                                                </Link>
                                            </Button>
                                        )}
                                        {inventory[room.id]?.unified && (
                                            // IV-10b: lembar cek kamar di Sarpras.
                                            <Button size="sm" asChild>
                                                <Link
                                                    href={`${sarprasRoomUrl(room.id)}/cek`}
                                                >
                                                    Cek barang kamar
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                    {inventory[room.id]?.unified && (
                                        <p className="text-xs text-muted-foreground">
                                            Barang kamar dikelola di Sarpras.
                                        </p>
                                    )}
                                    {inventory[room.id] &&
                                        !inventory[room.id].unified && (
                                            <p className="text-xs text-muted-foreground">
                                                Inventaris:{' '}
                                                {inventory[room.id].items}{' '}
                                                barang ·{' '}
                                                {inventory[room.id].units} unit
                                                {inventory[room.id]
                                                    .problem_units > 0 &&
                                                    ` · ${inventory[room.id].problem_units} rusak/hilang`}{' '}
                                                ·{' '}
                                                {inventory[room.id]
                                                    .last_checked_on
                                                    ? `dicek ${inventoryDate(inventory[room.id].last_checked_on ?? '')}`
                                                    : 'belum pernah dicek'}
                                            </p>
                                        )}
                                    {overCapacity && (
                                        <p className="flex items-center gap-1 text-sm text-destructive">
                                            <TriangleAlert className="size-4" />
                                            Kamar kelebihan muatan. Hubungi
                                            pengurus asrama.
                                        </p>
                                    )}
                                    {others.length > 1 && (
                                        <p className="text-xs text-muted-foreground">
                                            Wali kamar:{' '}
                                            {others
                                                .map((row) => row.name)
                                                .join(', ')}
                                        </p>
                                    )}
                                </div>

                                {holders.length === 0 ? (
                                    <Empty>Kamar ini belum berpenghuni.</Empty>
                                ) : (
                                    <ul className="divide-y rounded-lg border">
                                        {holders.map((row) => (
                                            <li
                                                key={row.id}
                                                className="space-y-0.5 px-3 py-2"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="font-medium break-words">
                                                        {row.name}
                                                    </span>
                                                    <PlacementStatusBadge
                                                        row={row}
                                                    />
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    {row.category === 'PENGAWAS'
                                                        ? 'Pengawas'
                                                        : row.detail}{' '}
                                                    · {resourceText(row)}
                                                </p>
                                                <ResourceWarning row={row} />
                                                {health[row.membership_id] && (
                                                    <HealthNotesDetails
                                                        notes={
                                                            health[
                                                                row
                                                                    .membership_id
                                                            ]
                                                        }
                                                    />
                                                )}
                                                {permits[row.membership_id] ? (
                                                    <div className="space-y-1.5 rounded-lg border p-2">
                                                        <PermitBadges
                                                            row={
                                                                permits[
                                                                    row
                                                                        .membership_id
                                                                ]
                                                            }
                                                        />
                                                        <PermitDetails
                                                            row={
                                                                permits[
                                                                    row
                                                                        .membership_id
                                                                ]
                                                            }
                                                        />
                                                        <PermitActions
                                                            row={
                                                                permits[
                                                                    row
                                                                        .membership_id
                                                                ]
                                                            }
                                                            noteMax={
                                                                permitOptions.noteMax
                                                            }
                                                        />
                                                    </div>
                                                ) : (
                                                    row.status === 'AKTIF' &&
                                                    row.category ===
                                                        'PENGHUNI' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="mt-1 mr-2"
                                                            onClick={() =>
                                                                setPermitFor({
                                                                    placement_id:
                                                                        row.id,
                                                                    name: row.name,
                                                                    room: room.code,
                                                                })
                                                            }
                                                        >
                                                            <DoorOpen />
                                                            Catat izin
                                                        </Button>
                                                    )
                                                )}
                                                {visits[row.membership_id] ? (
                                                    <div className="space-y-1.5 rounded-lg border p-2">
                                                        <p className="text-xs font-medium text-muted-foreground">
                                                            Sedang dikunjungi
                                                        </p>
                                                        <VisitSummary
                                                            row={
                                                                visits[
                                                                    row
                                                                        .membership_id
                                                                ]
                                                            }
                                                        />
                                                        <VisitEndButton
                                                            row={
                                                                visits[
                                                                    row
                                                                        .membership_id
                                                                ]
                                                            }
                                                        />
                                                    </div>
                                                ) : (
                                                    row.status === 'AKTIF' &&
                                                    row.category ===
                                                        'PENGHUNI' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="mt-1 mr-2"
                                                            onClick={() =>
                                                                setVisitFor({
                                                                    placement_id:
                                                                        row.id,
                                                                    name: row.name,
                                                                    room: room.code,
                                                                    dormitory_id:
                                                                        dormitoryId,
                                                                    guardians:
                                                                        guardians[
                                                                            row
                                                                                .membership_id
                                                                        ] ?? [],
                                                                })
                                                            }
                                                        >
                                                            <Users />
                                                            Catat kunjungan
                                                        </Button>
                                                    )
                                                )}
                                                {row.status === 'AKTIF' &&
                                                    row.category ===
                                                        'PENGHUNI' && (
                                                        <div className="mt-1 flex flex-wrap items-center gap-2">
                                                            <PointsBadge
                                                                points={
                                                                    violationStandings[
                                                                        row
                                                                            .membership_id
                                                                    ]?.points ??
                                                                    0
                                                                }
                                                                sanction={
                                                                    violationStandings[
                                                                        row
                                                                            .membership_id
                                                                    ]
                                                                        ?.sanction ??
                                                                    null
                                                                }
                                                            />
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    setViolationFor(
                                                                        {
                                                                            placement_id:
                                                                                row.id,
                                                                            organization_id:
                                                                                organizationId,
                                                                            name: row.name,
                                                                            room: room.code,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <ShieldAlert />
                                                                Catat
                                                                pelanggaran
                                                            </Button>
                                                        </div>
                                                    )}
                                                {openMutations[row.id] ? (
                                                    <p className="flex items-center gap-1 text-xs text-primary dark:text-accent-foreground">
                                                        <ArrowRightLeft className="size-3.5" />
                                                        Mutasi diajukan ke{' '}
                                                        {
                                                            openMutations[
                                                                row.id
                                                            ].to_room
                                                        }
                                                        , menunggu persetujuan
                                                    </p>
                                                ) : (
                                                    row.status === 'AKTIF' &&
                                                    row.category ===
                                                        'PENGHUNI' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="mt-1"
                                                            onClick={() =>
                                                                setMoving(row)
                                                            }
                                                        >
                                                            <ArrowRightLeft />
                                                            Ajukan mutasi
                                                        </Button>
                                                    )
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        );
                    },
                )}
            </div>

            {permitFor && (
                <PermitRequestDialog
                    open
                    onOpenChange={(open) => !open && setPermitFor(null)}
                    options={permitOptions}
                    preset={permitFor}
                />
            )}

            {violationFor && (
                <ViolationRecordDialog
                    open
                    onOpenChange={(open) => !open && setViolationFor(null)}
                    options={violationOptions}
                    catalogs={violationCatalogs}
                    preset={violationFor}
                />
            )}

            {visitFor && (
                <VisitRecordDialog
                    open
                    onOpenChange={(open) => !open && setVisitFor(null)}
                    options={visitOptions}
                    schedules={visitSchedules}
                    scheduleOpen={visitScheduleOpen}
                    preset={visitFor}
                />
            )}

            {moving && (
                <MutationDialog
                    row={moving}
                    onClose={() => setMoving(null)}
                    canRequest
                    canEmergency={false}
                    emergencyCategories={[]}
                    hasOpenRequest={false}
                />
            )}
        </>
    );
}
