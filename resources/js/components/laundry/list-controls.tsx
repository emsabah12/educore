import { Button } from '@/components/ui/button';

export const statusOptions = [
    { value: 'BERJALAN', label: 'Berjalan & akan mulai' },
    { value: 'SELESAI', label: 'Selesai & batal' },
    { value: 'SEMUA', label: 'Semua' },
];

export const formatDate = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

/** Periode peserta, mis. "1 Jan 2027 – sekarang" atau "mulai 15 Jan 2027". */
export const formatPeriod = (
    startOn: string,
    endOn: string | null,
    upcoming: boolean,
) => {
    if (endOn) {
        return `${formatDate(startOn)} – ${formatDate(endOn)}`;
    }

    return upcoming
        ? `mulai ${formatDate(startOn)}`
        : `${formatDate(startOn)} – sekarang`;
};

/** Navigasi halaman daftar peserta; tidak tampil bila hanya satu halaman. */
export function Pager({
    page,
    lastPage,
    onChange,
}: {
    page: number;
    lastPage: number;
    onChange: (page: number) => void;
}) {
    if (lastPage <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Halaman"
            className="flex items-center justify-between gap-2"
        >
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={page <= 1}
                onClick={() => onChange(page - 1)}
            >
                Sebelumnya
            </Button>
            <span className="text-sm text-muted-foreground">
                Halaman {page} dari {lastPage}
            </span>
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={page >= lastPage}
                onClick={() => onChange(page + 1)}
            >
                Berikutnya
            </Button>
        </nav>
    );
}
