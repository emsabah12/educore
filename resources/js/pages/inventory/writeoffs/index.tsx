import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus, Search } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import type { Option } from '@/components/inventory/asset';
import { WriteoffList } from '@/components/inventory/writeoff';
import type { WriteoffRow } from '@/components/inventory/writeoff';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Filters = {
    tab: 'menunggu' | 'selesai';
    q: string;
    lembaga: string | null;
};

type Props = {
    filters: Filters;
    writeoffs: WriteoffRow[];
    page: { current: number; last: number; total: number };
    decidable: number;
    organizations: Option[];
    canSubmit: boolean;
};

const BASE = '/sarpras/penghapusan';

/**
 * Sarpras → Penghapusan (PRD-013 §11.4, IV-7a): tab Menunggu persetujuan (lencana = yang bisa saya putuskan) dan
 * Selesai (disetujui/ditolak/dibatalkan).
 */
export default function InventoryWriteoffs({
    filters,
    writeoffs,
    page,
    decidable,
    organizations,
    canSubmit,
}: Props) {
    const visit = (next: Partial<Filters> & { page?: number }) =>
        router.get(
            BASE,
            Object.fromEntries(
                Object.entries({ ...filters, ...next }).filter(
                    ([key, value]) =>
                        value !== null &&
                        value !== '' &&
                        !(key === 'tab' && value === 'menunggu') &&
                        !(key === 'page' && value === 1),
                ),
            ),
            { preserveState: true, preserveScroll: true },
        );

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const value = new FormData(event.currentTarget).get('q');
        visit({ q: typeof value === 'string' ? value : '', page: 1 });
    };

    const filtered = filters.q !== '' || filters.lembaga !== null;

    return (
        <>
            <Head title="Penghapusan aset" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Penghapusan aset"
                        description="Barang rusak berat, hilang, atau usang dikeluarkan dari daftar aktif sesudah disetujui. Di atas batas nilai perlu persetujuan Yayasan."
                    />
                    {canSubmit && (
                        <Button asChild>
                            <Link href={`${BASE}/ajukan`}>
                                <Plus />
                                Ajukan penghapusan
                            </Link>
                        </Button>
                    )}
                </div>

                <PageTabs
                    label="Bagian penghapusan"
                    value={filters.tab}
                    onChange={(tab) => visit({ tab, page: 1 })}
                    tabs={[
                        {
                            value: 'menunggu',
                            label: 'Menunggu persetujuan',
                            badge: decidable,
                        },
                        { value: 'selesai', label: 'Selesai' },
                    ]}
                />

                <section className="rounded-xl border">
                    <div className="grid gap-3 border-b p-4 sm:grid-cols-[2fr_1fr]">
                        <form
                            onSubmit={submit}
                            role="search"
                            className="relative"
                        >
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                name="q"
                                type="search"
                                defaultValue={filters.q}
                                placeholder="Cari nomor, kode, atau nama barang…"
                                aria-label="Cari pengajuan"
                                className="pl-9"
                                maxLength={100}
                            />
                        </form>
                        {organizations.length > 1 && (
                            <select
                                aria-label="Lembaga pemilik"
                                className={selectClass}
                                value={filters.lembaga ?? ''}
                                onChange={(event) =>
                                    visit({
                                        lembaga: event.target.value || null,
                                        page: 1,
                                    })
                                }
                            >
                                <option value="">Semua lembaga</option>
                                {organizations.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>

                    <WriteoffList
                        rows={writeoffs}
                        empty={
                            filtered
                                ? 'Tidak ada pengajuan yang cocok dengan saringan.'
                                : filters.tab === 'menunggu'
                                  ? 'Tidak ada pengajuan yang menunggu persetujuan.'
                                  : 'Belum ada pengajuan yang selesai.'
                        }
                    />

                    {page.last > 1 && (
                        <nav
                            aria-label="Halaman pengajuan"
                            className="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm"
                        >
                            <span className="text-muted-foreground">
                                Halaman {page.current} dari {page.last}
                            </span>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={page.current <= 1}
                                    onClick={() =>
                                        visit({ page: page.current - 1 })
                                    }
                                >
                                    <ChevronLeft />
                                    Sebelumnya
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={page.current >= page.last}
                                    onClick={() =>
                                        visit({ page: page.current + 1 })
                                    }
                                >
                                    Berikutnya
                                    <ChevronRight />
                                </Button>
                            </div>
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
}
