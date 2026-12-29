import { Head, Link, usePage } from '@inertiajs/react';
import { UserPlus, WashingMachine } from 'lucide-react';
import { useState } from 'react';
import {
    IssuedPasswordDialog,
    useIssuedPassword,
} from '@/components/core/issued-password';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import { MemberAccountForm } from '@/components/partner/member-account-form';
import { PartnerMembers } from '@/components/partner/partner-members';
import type { PartnerMemberRow } from '@/components/partner/partner-members';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Business = {
    contact_name: string;
    phone: string;
    bank_name: string;
    account_number: string;
    account_holder: string;
    units: {
        id: string;
        kind_label: string;
        organization: string;
        is_active: boolean;
    }[];
};

type Props = {
    businessName: string;
    roleLabel: string;
    /** Hanya dikirim server ke penanggung jawab. */
    business: Business | null;
    employees: PartnerMemberRow[];
};

/** Usaha saya (PRD-015 §6.3, MT-1b): halaman mitra yang sedang login. */
export default function MyBusiness({
    businessName,
    roleLabel,
    business,
    employees,
}: Props) {
    const [adding, setAdding] = useState(false);
    const issued = useIssuedPassword();
    const hasLaundry =
        usePage().props.myBusiness?.kinds.includes('LAUNDRY') ?? false;

    return (
        <>
            <Head title="Usaha saya" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Heading
                    title={businessName}
                    description={`Anda masuk sebagai ${roleLabel.toLowerCase()} mitra.`}
                />

                {hasLaundry && (
                    <Button variant="outline" className="w-fit" asChild>
                        <Link href="/usaha-saya/peserta-laundry">
                            <WashingMachine />
                            Lihat peserta laundry
                        </Link>
                    </Button>
                )}

                {!business && !hasLaundry && (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        Belum ada data yang perlu ditampilkan. Data pekerjaan
                        usaha ini akan muncul di sini.
                    </p>
                )}

                {business && (
                    <>
                        <section
                            aria-labelledby="business-title"
                            className="space-y-4 rounded-xl border p-5"
                        >
                            <div>
                                <h2 id="business-title" className="font-medium">
                                    Data usaha
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Bila ada yang perlu diubah, termasuk
                                    rekening, hubungi petugas pesantren.
                                </p>
                            </div>
                            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                {[
                                    ['Penanggung jawab', business.contact_name],
                                    ['Nomor HP', business.phone],
                                    [
                                        'Rekening',
                                        `${business.bank_name} ${business.account_number}`,
                                    ],
                                    [
                                        'Pemilik rekening',
                                        business.account_holder,
                                    ],
                                ].map(([label, value]) => (
                                    <div key={label} className="min-w-0">
                                        <dt className="text-xs text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="text-sm break-words">
                                            {value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                            <div className="space-y-1.5">
                                <h3 className="text-xs text-muted-foreground">
                                    Tempat usaha
                                </h3>
                                {business.units.length === 0 ? (
                                    <p className="text-sm">
                                        Belum ada tempat usaha.
                                    </p>
                                ) : (
                                    <ul className="flex flex-wrap gap-1.5">
                                        {business.units.map((unit) => (
                                            <li key={unit.id}>
                                                <Badge
                                                    variant={
                                                        unit.is_active
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                    className="whitespace-normal"
                                                >
                                                    {unit.kind_label} ·{' '}
                                                    {unit.organization}
                                                    {!unit.is_active &&
                                                        ' (nonaktif)'}
                                                </Badge>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </section>

                        <section
                            aria-labelledby="employees-title"
                            className="rounded-xl border"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                                <div className="min-w-0">
                                    <h2
                                        id="employees-title"
                                        className="font-medium"
                                    >
                                        Pegawai
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        Pegawai Anda login dengan akunnya
                                        sendiri dan hanya melihat data usaha
                                        ini.
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    onClick={() => setAdding(true)}
                                >
                                    <UserPlus />
                                    Tambah pegawai
                                </Button>
                            </div>
                            <PartnerMembers
                                members={employees}
                                baseUrl="/usaha-saya/pegawai"
                                emptyText="Belum ada pegawai."
                            />
                        </section>

                        <FormDialog
                            open={adding}
                            onOpenChange={setAdding}
                            title="Tambah pegawai"
                            description="Kata sandi sementara tampil satu kali setelah akun dibuat."
                        >
                            <MemberAccountForm
                                action="/usaha-saya/pegawai"
                                onDone={() => setAdding(false)}
                            />
                        </FormDialog>
                        <IssuedPasswordDialog
                            issued={issued.value}
                            onClose={issued.clear}
                        />
                    </>
                )}
            </div>
        </>
    );
}
