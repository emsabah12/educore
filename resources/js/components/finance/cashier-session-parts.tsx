import { Badge } from '@/components/ui/badge';

export type SessionRow = {
    id: string;
    organization_id: string;
    organization: string;
    cashier: string;
    date: string;
    status: 'TERBUKA' | 'DIHITUNG' | 'DITUTUP' | 'DIKEMBALIKAN' | 'DIPERIKSA';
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
    /** Selisih menurut hitungan bendahara; null selama belum diperiksa. */
    final_difference: number | null;
};

export type SessionDetail = SessionRow & {
    counts: { value: number; pieces: number }[];
    first_counted_amount: number | null;
    count_attempts: number;
    difference_note: string | null;
    opened_time: string;
    closed_time: string | null;
    /** Angka sistem sesudah koreksi; dibekukan saat diperiksa. */
    current_expected: number | null;
    verified_amount: number | null;
    verified_note: string | null;
    verified_by: string | null;
    verified_on: string | null;
    returned_note: string | null;
    returned_by: string | null;
    return_count: number;
};

export type SessionMove = {
    id: string;
    label: string;
    number: string | null;
    name: string;
    method: string;
    cash: boolean;
    /** + masuk, − keluar. */
    amount: number;
    time: string;
    status: 'SAH' | 'BATAL';
    /** Dibatalkan sesudah sesi ditutup. */
    corrected: boolean;
    url: string | null;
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

export const signedRupiah = (amount: number) =>
    `${amount < 0 ? '−' : '+'} ${formatRupiah(Math.abs(amount))}`;

export function SessionBadge({ session }: { session: SessionRow }) {
    return (
        <span className="flex flex-wrap gap-1">
            <Badge
                variant={
                    session.status === 'DIPERIKSA'
                        ? 'outline'
                        : session.status === 'DIKEMBALIKAN'
                          ? 'destructive'
                          : 'secondary'
                }
            >
                {session.status_label}
            </Badge>
            {session.stale && <Badge variant="destructive">Lupa ditutup</Badge>}
        </span>
    );
}
