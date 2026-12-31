import { Badge } from '@/components/ui/badge';

export type SessionRow = {
    id: string;
    organization_id: string;
    organization: string;
    cashier: string;
    date: string;
    status: 'TERBUKA' | 'DIHITUNG' | 'DITUTUP';
    status_label: string;
    /** Belum ditutup padahal harinya sudah berganti. */
    stale: boolean;
    opening_amount: number;
    /** Angka sistem; null selama uangnya belum dihitung (PRD-017 §4). */
    cash_in: number | null;
    cash_out: number | null;
    expected_amount: number | null;
    counted_amount: number | null;
    difference: number | null;
};

const rupiah = new Intl.NumberFormat('id-ID');
const dateFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'full' });

export const formatNumber = (value: number) => rupiah.format(value);
export const formatRupiah = (amount: number) => `Rp ${rupiah.format(amount)}`;

export function formatDay(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
}

export function differenceText(difference: number): string {
    if (difference === 0) {
        return 'Cocok';
    }

    return `${difference < 0 ? 'Kurang' : 'Lebih'} ${formatRupiah(Math.abs(difference))}`;
}

export function SessionBadge({ session }: { session: SessionRow }) {
    return (
        <span className="flex flex-wrap gap-1">
            <Badge
                variant={session.status === 'DITUTUP' ? 'outline' : 'secondary'}
            >
                {session.status_label}
            </Badge>
            {session.stale && <Badge variant="destructive">Lupa ditutup</Badge>}
        </span>
    );
}
