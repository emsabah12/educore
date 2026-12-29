import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import {
    formatRupiah,
    SettlementItems,
} from '@/components/partner/settlement-parts';
import type { SettlementItem } from '@/components/partner/settlement-parts';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    target: {
        partner_id: string;
        partner: string;
        organization_id: string;
        organization: string;
    };
    cutoff: string;
    today: string;
    draft: {
        items: SettlementItem[];
        subtotals: {
            kind_label: string;
            count: number;
            gross: number;
            fee: number;
            net: number;
        }[];
        count: number;
        total: number;
    };
};

/** Pratinjau lalu simpan settlement (PRD-015 §7 butir 2–4, MT-2). */
export default function SettlementCreate({
    target,
    cutoff,
    today,
    draft,
}: Props) {
    return (
        <>
            <Head title="Buat settlement" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href="/mitra/settlement"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke settlement
                </Link>
                <Heading
                    title={`Settlement ${target.partner}`}
                    description={`${target.organization}. Periksa rinciannya sebelum diajukan.`}
                />

                <div className="grid max-w-xs gap-1.5">
                    <Label htmlFor="cutoff">Bayarkan hak sampai tanggal</Label>
                    <Input
                        id="cutoff"
                        type="date"
                        max={today}
                        defaultValue={cutoff}
                        onChange={(event) => {
                            if (
                                event.target.value &&
                                event.target.value <= today
                            ) {
                                router.get(
                                    '/mitra/settlement/buat',
                                    {
                                        mitra: target.partner_id,
                                        lembaga: target.organization_id,
                                        cutoff: event.target.value,
                                    },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                        replace: true,
                                    },
                                );
                            }
                        }}
                    />
                    <p className="text-xs text-muted-foreground">
                        Tagihan yang dibayar di muka baru ikut setelah bulannya
                        tiba.
                    </p>
                </div>

                {draft.count === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        Tidak ada hak yang bisa dibayarkan sampai tanggal itu.
                    </p>
                ) : (
                    <>
                        {draft.subtotals.length > 1 && (
                            <ul className="space-y-1 text-sm">
                                {draft.subtotals.map((row) => (
                                    <li key={row.kind_label}>
                                        {row.kind_label}: {row.count} hak,{' '}
                                        {formatRupiah(row.net)}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <Form
                            action="/mitra/settlement"
                            method="post"
                            errorBag="settlement"
                            options={{ preserveScroll: true }}
                            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="partner_id"
                                        value={target.partner_id}
                                    />
                                    <input
                                        type="hidden"
                                        name="organization_id"
                                        value={target.organization_id}
                                    />
                                    <input
                                        type="hidden"
                                        name="cutoff_on"
                                        value={cutoff}
                                    />
                                    <input
                                        type="hidden"
                                        name="expected_total"
                                        value={draft.total}
                                    />
                                    <div>
                                        <p className="text-sm text-muted-foreground">
                                            Yang dibayarkan ke mitra
                                        </p>
                                        <p className="text-xl font-semibold tabular-nums">
                                            {formatRupiah(draft.total)}
                                        </p>
                                        <InputError
                                            message={
                                                errors.cutoff_on ?? errors.form
                                            }
                                        />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        Ajukan pembayaran
                                    </Button>
                                </>
                            )}
                        </Form>
                        <SettlementItems
                            items={draft.items}
                            total={draft.total}
                        />
                    </>
                )}
            </div>
        </>
    );
}
