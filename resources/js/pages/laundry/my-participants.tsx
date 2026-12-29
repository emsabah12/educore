import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Search } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import {
    formatPeriod,
    Pager,
    statusOptions,
} from '@/components/laundry/list-controls';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    businessName: string;
    filters: { status: string; search: string };
    participants: {
        rows: {
            id: string;
            name: string;
            student_number: string | null;
            classes: string[];
            organization: string;
            start_on: string;
            end_on: string | null;
            status_label: string;
        }[];
        total: number;
        people: number;
        page: number;
        last_page: number;
    };
};

/** Usaha saya → Peserta laundry (PRD-014 §9): mitra hanya melihat pesertanya sendiri. */
export default function MyLaundryParticipants({
    businessName,
    filters,
    participants,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const visit = (overrides: Record<string, string | number>) =>
        router.get(
            '/usaha-saya/peserta-laundry',
            { status: filters.status, cari: filters.search, ...overrides },
            { preserveState: true, preserveScroll: true },
        );

    return (
        <>
            <Head title="Peserta laundry" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href="/usaha-saya"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Usaha saya
                </Link>
                <Heading
                    title="Peserta laundry"
                    description={`Santri yang dilayani ${businessName}. Bila ada yang keliru, hubungi pengurus pesantren.`}
                />

                <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="my-status">Status</Label>
                        <select
                            id="my-status"
                            className={selectClass}
                            value={filters.status}
                            onChange={(event) =>
                                visit({ status: event.target.value })
                            }
                        >
                            {statusOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.value === 'SELESAI'
                                        ? 'Selesai'
                                        : option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <form
                        className="grid gap-1.5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            visit({ cari: search });
                        }}
                    >
                        <Label htmlFor="my-search">Cari</Label>
                        <div className="grid grid-cols-[minmax(0,1fr)_auto] gap-2">
                            <Input
                                id="my-search"
                                value={search}
                                maxLength={100}
                                placeholder="Nama atau NIS"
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

                <p className="text-sm text-muted-foreground">
                    {participants.people} santri
                </p>

                {participants.rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        {filters.search
                            ? 'Tidak ada peserta yang cocok.'
                            : 'Belum ada peserta dengan status ini.'}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {participants.rows.map((row) => (
                            <li key={row.id} className="space-y-1 p-4">
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="font-medium break-words">
                                        {row.name}
                                    </span>
                                    {row.status_label !== 'Aktif' && (
                                        <Badge variant="outline">
                                            {row.status_label}
                                        </Badge>
                                    )}
                                </div>
                                <p className="text-sm break-words text-muted-foreground">
                                    {[
                                        row.student_number &&
                                            `NIS ${row.student_number}`,
                                        ...row.classes,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ') || row.organization}
                                </p>
                                <p className="text-sm">
                                    {formatPeriod(
                                        row.start_on,
                                        row.end_on,
                                        row.status_label === 'Akan mulai',
                                    )}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}

                <Pager
                    page={participants.page}
                    lastPage={participants.last_page}
                    onChange={(page) => visit({ halaman: page })}
                />
            </div>
        </>
    );
}
