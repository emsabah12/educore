import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { Option } from '@/components/academic/student-actions';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import type { LessonSlotForm } from '@/lib/lesson-slots';

/* Bagian bersama menu Jadwal pelajaran: tab, pilihan lembaga/tahun/jadwal, pemilih kelas atau guru (PRD-002 §28). */

/** Data yang sama di tampilan per kelas dan per guru. */
export type BoardProps = {
    filters: {
        lembaga: string | null;
        tahun: string | null;
        /** Periode jadwal khusus; null = jadwal reguler. */
        jadwal: string | null;
    };
    options: { organizations: Option[]; years: Option[]; periods: Option[] };
    /** Kelas atau guru yang sedang dibuka. */
    selected: string | null;
    period: { id: string; draft: boolean } | null;
    lessonSlots: LessonSlotForm | null;
    canManage: boolean;
    lessonAttendance: boolean;
};

const URLS = {
    kelas: '/akademik/jadwal-pelajaran',
    guru: '/akademik/jadwal-pelajaran/guru',
};

export function BoardHeader({
    view,
    filters,
    options,
    items,
    selected,
    description,
}: Pick<BoardProps, 'filters' | 'options' | 'selected'> & {
    view: 'kelas' | 'guru';
    /** Pilihan kelas atau guru. */
    items: Option[];
    description: string;
}) {
    const open = (
        next: Record<string, string | null>,
        to: 'kelas' | 'guru' = view,
    ) =>
        router.get(
            URLS[to],
            Object.fromEntries(
                Object.entries(next).filter(([, value]) => Boolean(value)),
            ) as Record<string, string>,
            { preserveScroll: true, replace: true },
        );
    const openItem = (id: string) => open({ ...filters, [view]: id });
    const index = items.findIndex((option) => option.value === selected);
    const noun = view === 'kelas' ? 'Kelas' : 'Guru';

    return (
        <>
            <Heading title="Jadwal pelajaran" description={description} />

            <PageTabs
                tabs={[
                    { value: 'kelas', label: 'Per kelas' },
                    { value: 'guru', label: 'Per guru' },
                ]}
                label="Tampilan jadwal"
                value={view}
                onChange={(next) => open(filters, next)}
            />

            {options.organizations.length === 0 ? (
                <BoardEmpty>
                    Belum ada lembaga yang bisa Anda buka dari lembaga kerja
                    ini.
                </BoardEmpty>
            ) : (
                <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-3 rounded-xl border p-4">
                    <Picker
                        id="board-organization"
                        label="Lembaga"
                        options={options.organizations}
                        value={filters.lembaga}
                        onChange={(lembaga) => open({ lembaga })}
                    />
                    <Picker
                        id="board-year"
                        label="Tahun ajaran"
                        options={options.years}
                        value={filters.tahun}
                        empty="Belum ada tahun ajaran"
                        onChange={(tahun) =>
                            open({ lembaga: filters.lembaga, tahun })
                        }
                    />
                    <Picker
                        id="board-period"
                        label="Jadwal"
                        options={[
                            { value: '', label: 'Reguler' },
                            ...options.periods,
                        ]}
                        value={filters.jadwal ?? ''}
                        onChange={(jadwal) =>
                            open({ ...filters, jadwal, [view]: selected })
                        }
                    />
                    <div className="flex items-end gap-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label={`${noun} sebelumnya`}
                            disabled={index <= 0}
                            onClick={() => openItem(items[index - 1].value)}
                        >
                            <ChevronLeft />
                        </Button>
                        <div className="min-w-0 flex-1">
                            <Picker
                                id="board-item"
                                label={noun}
                                options={items}
                                value={selected}
                                empty={`Belum ada ${noun.toLowerCase()}`}
                                onChange={openItem}
                            />
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label={`${noun} berikutnya`}
                            disabled={index < 0 || index >= items.length - 1}
                            onClick={() => openItem(items[index + 1].value)}
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                </div>
            )}
        </>
    );
}

function Picker({
    id,
    label,
    options,
    value,
    empty,
    onChange,
}: {
    id: string;
    label: string;
    options: Option[];
    value: string | null;
    empty?: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value ?? ''}
                disabled={options.length === 0}
                onChange={(event) => onChange(event.target.value)}
            >
                {options.length === 0 && <option value="">{empty}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

export function BoardEmpty({ children }: { children: React.ReactNode }) {
    return (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}
