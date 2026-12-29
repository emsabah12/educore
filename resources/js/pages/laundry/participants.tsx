import { Head, Link, router } from '@inertiajs/react';
import { FileUp, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import {
    formatPeriod,
    Pager,
    statusOptions,
} from '@/components/laundry/list-controls';
import {
    AddParticipantForm,
    EndParticipantForm,
    SwitchPartnerForm,
} from '@/components/laundry/participant-forms';
import type {
    ParticipantRef,
    PartnerOption,
} from '@/components/laundry/participant-forms';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Option = { value: string; label: string };

type Row = ParticipantRef & {
    student_number: string | null;
    schools: { organization_id: string; name: string; class: string | null }[];
    end_on: string | null;
    status: 'AKAN_MULAI' | 'AKTIF' | 'SELESAI' | 'BATAL';
    status_label: string;
    end_label: string | null;
    end_reason: string | null;
    can_switch: boolean;
    can_stop: boolean;
    can_cancel: boolean;
};

type Props = {
    organizations: Option[];
    filters: {
        organization: string | null;
        status: string;
        partner: string | null;
        school: string | null;
        class: string | null;
        search: string;
    };
    options: { partners: Option[]; schools: Option[]; classes: Option[] };
    participants: {
        rows: Row[];
        total: number;
        people: number;
        page: number;
        last_page: number;
    };
    canManage: boolean;
    partners: PartnerOption[];
    today: string;
};

type Action = { kind: 'switch' | 'stop' | 'cancel'; row: Row };

const titles = {
    switch: 'Ganti mitra laundry',
    stop: 'Berhenti laundry',
    cancel: 'Batalkan kepesertaan',
};

/** Laundry → Peserta (PRD-014 §5, §10; LD-1). */
export default function LaundryParticipants({
    organizations,
    filters,
    options,
    participants,
    canManage,
    partners,
    today,
}: Props) {
    const [adding, setAdding] = useState(false);
    const [action, setAction] = useState<Action | null>(null);
    const [search, setSearch] = useState(filters.search);
    const close = () => setAction(null);

    const visit = (overrides: Record<string, string | number | null>) => {
        const query: Record<string, string | number | null> = {
            lembaga: filters.organization,
            status: filters.status,
            mitra: filters.partner,
            sekolah: filters.school,
            kelas: filters.class,
            cari: filters.search,
            ...overrides,
        };

        router.get(
            '/laundry/peserta',
            Object.fromEntries(
                Object.entries(query).filter(
                    ([, value]) => value !== null && value !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true },
        );
    };

    const filtered =
        filters.partner !== null ||
        filters.school !== null ||
        filters.search !== '';

    return (
        <>
            <Head title="Peserta laundry" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading
                        title="Peserta laundry"
                        description="Santri yang memakai laundry beserta mitra yang melayaninya."
                    />
                    {canManage && partners.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <Link
                                    href={`/laundry/impor/${filters.organization}`}
                                >
                                    <FileUp />
                                    Impor
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                onClick={() => setAdding(true)}
                            >
                                <Plus />
                                Tambah peserta
                            </Button>
                        </div>
                    )}
                </div>

                {organizations.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        Belum ada mitra laundry di lembaga Anda. Tambahkan mitra
                        dan tempat usahanya dulu lewat menu Mitra → Data mitra.
                    </p>
                ) : (
                    <>
                        <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-3">
                            <FilterSelect
                                id="filter-organization"
                                label="Lembaga"
                                value={filters.organization}
                                options={organizations}
                                onChange={(value) =>
                                    visit({
                                        lembaga: value,
                                        mitra: null,
                                        sekolah: null,
                                        kelas: null,
                                    })
                                }
                            />
                            <FilterSelect
                                id="filter-status"
                                label="Status"
                                value={filters.status}
                                options={statusOptions}
                                onChange={(value) => visit({ status: value })}
                            />
                            <FilterSelect
                                id="filter-partner"
                                label="Mitra"
                                value={filters.partner}
                                options={options.partners}
                                empty="Semua mitra"
                                onChange={(value) => visit({ mitra: value })}
                            />
                            <FilterSelect
                                id="filter-school"
                                label="Sekolah"
                                value={filters.school}
                                options={options.schools}
                                empty="Semua sekolah"
                                onChange={(value) =>
                                    visit({ sekolah: value, kelas: null })
                                }
                            />
                            {filters.school && options.classes.length > 0 && (
                                <FilterSelect
                                    id="filter-class"
                                    label="Kelas"
                                    value={filters.class}
                                    options={options.classes}
                                    empty="Semua kelas"
                                    onChange={(value) =>
                                        visit({ kelas: value })
                                    }
                                />
                            )}
                            <form
                                className="grid gap-1.5"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    visit({ cari: search });
                                }}
                            >
                                <Label htmlFor="filter-search">Cari</Label>
                                <div className="grid grid-cols-[minmax(0,1fr)_auto] gap-2">
                                    <Input
                                        id="filter-search"
                                        value={search}
                                        maxLength={100}
                                        placeholder="Nama, NISN, atau NIS"
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                    />
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        aria-label="Cari"
                                    >
                                        <Search />
                                    </Button>
                                </div>
                            </form>
                        </div>

                        {canManage && partners.length === 0 && (
                            <p className="rounded-lg border border-amber-600/30 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                                Tidak ada mitra laundry yang aktif di lembaga
                                ini, jadi peserta belum bisa ditambah.
                            </p>
                        )}

                        <p className="text-sm text-muted-foreground">
                            {participants.people} santri
                        </p>

                        {participants.rows.length === 0 ? (
                            <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                                {filtered
                                    ? 'Tidak ada peserta yang cocok dengan saringan ini.'
                                    : 'Belum ada peserta dengan status ini.'}
                            </p>
                        ) : (
                            <ul className="divide-y rounded-xl border">
                                {participants.rows.map((row) => (
                                    <ParticipantItem
                                        key={row.id}
                                        row={row}
                                        canManage={canManage}
                                        onAction={(kind) =>
                                            setAction({ kind, row })
                                        }
                                    />
                                ))}
                            </ul>
                        )}

                        <Pager
                            page={participants.page}
                            lastPage={participants.last_page}
                            onChange={(page) => visit({ halaman: page })}
                        />
                    </>
                )}
            </div>

            {canManage && filters.organization && (
                <FormDialog
                    open={adding}
                    onOpenChange={setAdding}
                    title="Tambah peserta laundry"
                >
                    <AddParticipantForm
                        organizationId={filters.organization}
                        partners={partners}
                        today={today}
                        onDone={() => setAdding(false)}
                    />
                </FormDialog>
            )}

            <FormDialog
                open={action !== null}
                onOpenChange={(open) => !open && close()}
                title={action ? titles[action.kind] : ''}
                description={action?.row.name}
            >
                {action?.kind === 'switch' && (
                    <SwitchPartnerForm
                        participant={action.row}
                        partners={partners}
                        today={today}
                        onDone={close}
                    />
                )}
                {(action?.kind === 'stop' || action?.kind === 'cancel') && (
                    <EndParticipantForm
                        participant={action.row}
                        mode={action.kind}
                        today={today}
                        onDone={close}
                    />
                )}
            </FormDialog>
        </>
    );
}

function ParticipantItem({
    row,
    canManage,
    onAction,
}: {
    row: Row;
    canManage: boolean;
    onAction: (kind: Action['kind']) => void;
}) {
    const current = row.status === 'AKTIF' || row.status === 'AKAN_MULAI';
    const schools = row.schools
        .map((school) => [school.name, school.class].filter(Boolean).join(' '))
        .join(' · ');

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 p-4">
            <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span
                        className={
                            'font-medium break-words ' +
                            (current ? '' : 'text-muted-foreground')
                        }
                    >
                        {row.name}
                    </span>
                    {row.status !== 'AKTIF' && (
                        <Badge variant="outline">{row.status_label}</Badge>
                    )}
                </div>
                <p className="text-sm break-words text-muted-foreground">
                    {[
                        row.student_number && `NIS ${row.student_number}`,
                        schools,
                    ]
                        .filter(Boolean)
                        .join(' · ') || 'Tanpa NIS'}
                </p>
                <p className="text-sm break-words">
                    {row.partner} ·{' '}
                    {row.status === 'BATAL'
                        ? 'tidak pernah berlaku'
                        : formatPeriod(
                              row.start_on,
                              row.end_on,
                              row.status === 'AKAN_MULAI',
                          )}
                </p>
                {row.end_label && (
                    <p className="text-xs break-words text-muted-foreground">
                        {row.end_label}
                        {row.end_reason && `: ${row.end_reason}`}
                    </p>
                )}
            </div>
            {canManage && (
                <div className="flex flex-wrap gap-2">
                    {row.can_switch && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => onAction('switch')}
                        >
                            Ganti mitra
                        </Button>
                    )}
                    {row.can_stop && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => onAction('stop')}
                        >
                            {row.end_on ? 'Ubah berhenti' : 'Berhenti'}
                        </Button>
                    )}
                    {row.can_cancel && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => onAction('cancel')}
                        >
                            Batalkan
                        </Button>
                    )}
                </div>
            )}
        </li>
    );
}

function FilterSelect({
    id,
    label,
    value,
    options,
    empty,
    onChange,
}: {
    id: string;
    label: string;
    value: string | null;
    options: Option[];
    empty?: string;
    onChange: (value: string | null) => void;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value || null)}
            >
                {empty && <option value="">{empty}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}
