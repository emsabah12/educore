import type { CardRow } from '@/components/laundry/card-table';
import { CardView } from '@/components/laundry/card-view';
import type { Option } from '@/components/laundry/option-select';

type Props = {
    filters: {
        organization: string | null;
        partner: string | null;
        year: string | null;
    };
    options: { organizations: Option[]; partners: Option[]; years: Option[] };
    months: string[];
    rows: CardRow[];
};

/** Laundry → Kartu Laundri untuk petugas. */
export default function LaundryCards({
    filters,
    options,
    months,
    rows,
}: Props) {
    return (
        <CardView
            url="/laundry/kartu"
            description="Keadaan tagihan laundry tiap santri per bulan, per mitra."
            selects={[
                {
                    param: 'lembaga',
                    label: 'Lembaga',
                    value: filters.organization,
                    options: options.organizations,
                },
                {
                    param: 'mitra',
                    label: 'Mitra',
                    value: filters.partner,
                    options: options.partners,
                },
                {
                    param: 'tahun',
                    label: 'Tahun ajaran',
                    value: filters.year,
                    options: options.years,
                },
            ]}
            noData="Belum ada kartu. Kartu terisi setelah ada peserta laundry di lembaga yang punya tahun ajaran."
            months={months}
            rows={rows}
        />
    );
}
