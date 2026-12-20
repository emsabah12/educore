import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, HandCoins, Search } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import type { Option } from '@/components/inventory/asset';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { LateBadge, LoanStatusBadge } from '@/components/inventory/loan';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type LoanRow = {
    id: string;
    borrower: string;
    borrower_kind: string;
    borrower_kind_label: string;
    responsible: string | null;
    organization: string;
    loaned_on: string | null;
    due_on: string;
    finished_on: string | null;
    status: string;
    status_label: string;
    late: boolean;
    items: number;
    outstanding: number;
};

type Filters = {
    tab: 'dipinjam' | 'pengajuan' | 'selesai';
    q: string;
    lembaga: string | null;
};

type Props = {
    filters: Filters;
    loans: LoanRow[];
    page: { current: number; last: number; total: number };
    organizations: Option[];
    canManage: boolean;
    pendingRequests: number;
    isPic: boolean;
};

const BASE = '/sarpras/peminjaman';

/**
 * Sarpras → Peminjaman (PRD-013 §9.4, IV-5a): tab Dipinjam (urut batas kembali, tanda Terlambat) dan Selesai.
 * IV-5b: tab Pengajuan (lencana = Diajukan di lembaga yang dikelola) dan tombol Ajukan pinjam untuk PIC ruangan.
 */
export default function InventoryLoans({
    filters,
    loans,
    page,
    organizations,
    canManage,
    pendingRequests,
    isPic,
}: Props) {
    const visit = (next: Partial<Filters> & { page?: number }) =>
        router.get(
            BASE,
            Object.fromEntries(
                Object.entries({ ...filters, ...next }).filter(
                    ([key, value]) =>
                        value !== null &&
                        value !== '' &&
                        !(key === 'tab' && value === 'dipinjam') &&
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

    return (
        <>
            <Head title="Peminjaman" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Peminjaman"
                        description="Aset tetap yang dipinjamkan ke pegawai atau siswa/santri untuk kegiatan."
                    />
                    {canManage && (
                        <Button asChild>
                            <Link href={`${BASE}/baru`}>
                                <HandCoins />
                                Catat peminjaman
                            </Link>
                        </Button>
                    )}
                    {!canManage && isPic && (
                        <Button asChild>
                            <Link href={`${BASE}/ajukan`}>
                                <HandCoins />
                                Ajukan pinjam
                            </Link>
                        </Button>
                    )}
                </div>

                <PageTabs
                    label="Bagian peminjaman"
                    value={filters.tab}
                    onChange={(tab) => visit({ tab, page: 1 })}
                    tabs={[
                        { value: 'dipinjam', label: 'Dipinjam' },
                        {
                            value: 'pengajuan',
                            label: 'Pengajuan',
                            badge: pendingRequests,
                        },
                        { value: 'selesai', label: 'Selesai' },
                    ]}
                />

                <section className="rounded-xl border">
                    <div className="grid gap-3 p-4 sm:grid-cols-[2fr_1fr]">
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
                                placeholder="Cari peminjam, kode, atau nama barang…"
                                aria-label="Cari peminjaman"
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

                    {loans.length === 0 ? (
                        <p className="border-t p-6 text-center text-sm text-muted-foreground">
                            {filters.q === '' && !filters.lembaga
                                ? filters.tab === 'dipinjam'
                                    ? 'Tidak ada barang yang sedang dipinjam.'
                                    : filters.tab === 'pengajuan'
                                      ? 'Tidak ada pengajuan yang menunggu.'
                                      : 'Belum ada peminjaman yang selesai.'
                                : 'Tidak ada peminjaman yang cocok dengan saringan.'}
                        </p>
                    ) : (
                        <ul className="divide-y border-t">
                            {loans.map((loan) => (
                                <li key={loan.id}>
                                    <Link
                                        href={`${BASE}/${loan.id}`}
                                        className={cn(
                                            'flex items-start justify-between gap-3 p-4 hover:bg-muted/40',
                                            loan.late &&
                                                'bg-red-50/60 dark:bg-red-950/20',
                                        )}
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <p className="font-semibold break-words">
                                                {loan.borrower}
                                                <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                    {loan.borrower_kind_label}
                                                </span>
                                            </p>
                                            {loan.responsible && (
                                                <p className="text-xs break-words text-muted-foreground">
                                                    Penanggung jawab:{' '}
                                                    {loan.responsible}
                                                </p>
                                            )}
                                            <p className="text-sm break-words text-muted-foreground">
                                                {formatNumber(loan.items)}{' '}
                                                barang · {loan.organization}
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 flex-col items-end gap-1 text-right text-sm">
                                            {loan.late ? (
                                                <LateBadge />
                                            ) : (
                                                <LoanStatusBadge
                                                    status={loan.status}
                                                    label={loan.status_label}
                                                />
                                            )}
                                            <span className="text-xs text-muted-foreground">
                                                {loan.status === 'SELESAI'
                                                    ? `Selesai ${formatDate(loan.finished_on)}`
                                                    : loan.status === 'DIAJUKAN'
                                                      ? `Rencana kembali ${formatDate(loan.due_on)}`
                                                      : `Kembali ${formatDate(loan.due_on)}`}
                                            </span>
                                            {loan.status === 'DIPINJAM' &&
                                                loan.outstanding <
                                                    loan.items && (
                                                    <span className="text-xs text-muted-foreground">
                                                        {formatNumber(
                                                            loan.items -
                                                                loan.outstanding,
                                                        )}{' '}
                                                        sudah kembali
                                                    </span>
                                                )}
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}

                    {page.last > 1 && (
                        <nav
                            aria-label="Halaman peminjaman"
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
