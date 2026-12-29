import type { CardRow } from '@/components/laundry/card-table';
import { CardView } from '@/components/laundry/card-view';
import type { Option } from '@/components/laundry/option-select';

type Props = {
    filters: { organization: string | null; year: string | null };
    options: { organizations: Option[]; years: Option[] };
    months: string[];
    rows: CardRow[];
};

/** Usaha saya → Kartu Laundri: mitra hanya melihat santri yang dilayaninya (PRD-014 §9). */
export default function MyLaundryCards({
    filters,
    options,
    months,
    rows,
}: Props) {
    return (
        <CardView
            url="/usaha-saya/kartu-laundri"
            description="Keadaan tagihan laundry santri yang Anda layani, per bulan."
            selects={[
                {
                    param: 'lembaga',
                    label: 'Lembaga',
                    value: filters.organization,
                    options: options.organizations,
                },
                {
                    param: 'tahun',
                    label: 'Tahun ajaran',
                    value: filters.year,
                    options: options.years,
                },
            ]}
            noData="Belum ada santri yang Anda layani."
            months={months}
            rows={rows}
        />
    );
}
