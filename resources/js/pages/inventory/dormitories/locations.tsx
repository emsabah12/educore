import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Action = 'TERTAUT' | 'BUAT' | 'TAUTKAN' | 'SALAH';

type PlanRow = {
    dm_id: string;
    dm_code: string;
    action: Action;
    code: string;
    name: string;
    message: string | null;
    location_id: string | null;
};

type Plan = {
    buildings: (PlanRow & { rooms: PlanRow[] })[];
    errors: number;
    actions: number;
    linked: number;
};

const ACTION: Record<Action, { label: string; className: string }> = {
    TERTAUT: { label: 'Sudah tertaut', className: 'bg-muted text-foreground' },
    BUAT: { label: 'Buat baru', className: 'bg-primary text-white' },
    TAUTKAN: {
        label: 'Tautkan ke yang ada',
        className: 'bg-emerald-600 text-white',
    },
    SALAH: { label: 'Salah', className: 'bg-destructive text-white' },
};

function ActionBadge({ action }: { action: Action }) {
    return (
        <Badge className={ACTION[action].className}>
            {ACTION[action].label}
        </Badge>
    );
}

/**
 * Buat lokasi dari asrama (PRD-013 IV-10 §14.2, OD-IV-46): pratinjau gedung & kamar aktif → simpan semua atau tidak.
 */
export default function DormitoryLocations({
    dormitory,
    plan,
}: {
    dormitory: { id: string; name: string; organization_id: string };
    plan: Plan;
}) {
    return (
        <>
            <Head title={`Lokasi dari ${dormitory.name}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/asrama"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Inventaris kamar asrama
                </Link>
                <Heading
                    title={`Buat lokasi dari ${dormitory.name}`}
                    description="Gedung asrama menjadi gedung Sarpras dan kamar menjadi ruangan berjenis Kamar asrama, saling tertaut. Kamar nonaktif tidak ikut. Bisa dijalankan ulang untuk kamar baru."
                />

                <p className="text-sm text-muted-foreground">
                    {plan.actions} akan dibuat/ditautkan · {plan.linked} sudah
                    tertaut ·{' '}
                    <span className={plan.errors > 0 ? 'text-destructive' : ''}>
                        {plan.errors} salah
                    </span>
                </p>

                {plan.buildings.length === 0 ? (
                    <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                        Asrama ini belum punya gedung aktif.
                    </p>
                ) : (
                    plan.buildings.map((building) => (
                        <section
                            key={building.dm_id}
                            className="space-y-2 rounded-xl border p-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="min-w-0 font-semibold break-words">
                                    Gedung {building.name}{' '}
                                    <span className="font-mono text-sm text-muted-foreground">
                                        {building.code}
                                    </span>
                                </p>
                                <ActionBadge action={building.action} />
                            </div>
                            {building.message && (
                                <p className="text-sm text-destructive">
                                    {building.message}
                                </p>
                            )}
                            {building.rooms.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Tidak ada kamar aktif.
                                </p>
                            ) : (
                                <ul className="divide-y rounded-lg border text-sm">
                                    {building.rooms.map((room) => (
                                        <li
                                            key={room.dm_id}
                                            className="flex flex-wrap items-start justify-between gap-2 px-3 py-2"
                                        >
                                            <div className="min-w-0">
                                                <p className="break-words">
                                                    {room.name}{' '}
                                                    <span className="font-mono text-xs text-muted-foreground">
                                                        {room.code}
                                                    </span>
                                                </p>
                                                {room.message && (
                                                    <p className="text-xs text-destructive">
                                                        {room.message}
                                                    </p>
                                                )}
                                            </div>
                                            <ActionBadge action={room.action} />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    ))
                )}

                <Form
                    action={`/sarpras/asrama/${dormitory.id}/lokasi`}
                    method="post"
                    className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 -mx-4 flex flex-col gap-2 border-t bg-background/95 px-4 py-3 backdrop-blur"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError message={errors.form} />
                            {plan.errors > 0 && (
                                <p className="text-sm text-destructive">
                                    Perbaiki baris Salah dulu (ubah kode di
                                    Asrama atau Sarpras), lalu muat ulang
                                    halaman ini.
                                </p>
                            )}
                            <Button
                                type="submit"
                                className="w-full sm:w-fit"
                                disabled={
                                    processing ||
                                    plan.errors > 0 ||
                                    plan.actions === 0
                                }
                            >
                                {processing && (
                                    <LoaderCircle className="animate-spin" />
                                )}
                                {plan.actions === 0
                                    ? 'Semua sudah tertaut'
                                    : `Simpan (${plan.actions})`}
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
