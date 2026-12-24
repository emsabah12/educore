import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Search } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import type { Option } from '@/components/inventory/asset';
import { DamageList } from '@/components/inventory/damage';
import type { DamageRow } from '@/components/inventory/damage';
import { MaintenanceList } from '@/components/inventory/maintenance';
import type { MaintenanceRow } from '@/components/inventory/maintenance';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Filters = {
    tab: 'masuk' | 'perbaikan' | 'riwayat';
    jenis: 'laporan' | 'perawatan';
    q: string;
    lembaga: string | null;
};

type Props = {
    filters: Filters;
    reports: DamageRow[];
    maintenances: MaintenanceRow[];
    page: { current: number; last: number; total: number };
    pending: number;
    running: number;
    organizations: Option[];
};

const BASE = '/sarpras/kerusakan';

/**
 * Sarpras → Kerusakan & perawatan (PRD-013 §10.4): tab Laporan masuk (urut terlama, lencana jumlah Dilaporkan),
 * Dalam perbaikan (IV-6b, perawatan Berjalan), dan Riwayat (laporan diproses atau perawatan selesai/dibatalkan).
 */
export default function InventoryDamageReports({
    filters,
    reports,
    maintenances,
    page,
    pending,
    running,
    organizations,
}: Props) {
    const visit = (next: Partial<Filters> & { page?: number }) =>
        router.get(
            BASE,
            Object.fromEntries(
                Object.entries({ ...filters, ...next }).filter(
                    ([key, value]) =>
                        value !== null &&
                        value !== '' &&
                        !(key === 'tab' && value === 'masuk') &&
                        !(key === 'jenis' && value === 'laporan') &&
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
            <Head title="Kerusakan & perawatan" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <Heading
                    title="Kerusakan & perawatan"
                    description="Laporan kerusakan aset dari pegawai. Cek barangnya, lalu terima (kondisi aset diperbarui) atau tolak."
                />

                <PageTabs
                    label="Bagian kerusakan"
                    value={filters.tab}
                    onChange={(tab) => visit({ tab, page: 1 })}
                    tabs={[
                        {
                            value: 'masuk',
                            label: 'Laporan masuk',
                            badge: pending,
                        },
                        {
                            value: 'perbaikan',
                            label: 'Dalam perbaikan',
                            badge: running,
                        },
                        { value: 'riwayat', label: 'Riwayat' },
                    ]}
                />

                <section className="rounded-xl border">
                    <div className="grid gap-3 border-b p-4 sm:grid-cols-[2fr_1fr_1fr]">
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
                                placeholder="Cari kode, nama barang, pelapor, atau vendor…"
                                aria-label="Cari laporan"
                                className="pl-9"
                                maxLength={100}
                            />
                        </form>
                        {filters.tab === 'riwayat' && (
                            <select
                                aria-label="Jenis riwayat"
                                className={selectClass}
                                value={filters.jenis}
                                onChange={(event) =>
                                    visit({
                                        jenis: event.target
                                            .value as Filters['jenis'],
                                        page: 1,
                                    })
                                }
                            >
                                <option value="laporan">
                                    Laporan kerusakan
                                </option>
                                <option value="perawatan">Perawatan</option>
                            </select>
                        )}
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

                    {filters.tab === 'perbaikan' ||
                    (filters.tab === 'riwayat' &&
                        filters.jenis === 'perawatan') ? (
                        <MaintenanceList
                            rows={maintenances}
                            empty={
                                filtered
                                    ? 'Tidak ada perawatan yang cocok dengan saringan.'
                                    : filters.tab === 'perbaikan'
                                      ? 'Tidak ada barang yang sedang dirawat.'
                                      : 'Belum ada perawatan yang selesai.'
                            }
                        />
                    ) : (
                        <DamageList
                            rows={reports}
                            href={(row) => `${BASE}/${row.id}`}
                            empty={
                                filtered
                                    ? 'Tidak ada laporan yang cocok dengan saringan.'
                                    : filters.tab === 'masuk'
                                      ? 'Tidak ada laporan kerusakan yang menunggu.'
                                      : 'Belum ada laporan yang diproses.'
                            }
                        />
                    )}

                    {page.last > 1 && (
                        <nav
                            aria-label="Halaman laporan"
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
