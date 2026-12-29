import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import { PartnerForm } from '@/components/partner/partner-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Unit = {
    id: string;
    kind: string;
    kind_label: string;
    organization: string;
    is_active: boolean;
};

type PartnerRow = {
    id: string;
    name: string;
    contact_name: string;
    phone: string;
    is_active: boolean;
    units: Unit[];
};

/**
 * Mitra → Data mitra (PRD-015 MT-1a). Petugas lembaga hanya menerima mitra & tempat usaha di lembaganya (disaring
 * server); tambah hanya dari lembaga kerja Seluruh Yayasan.
 */
export default function PartnerIndex({
    partners,
    canManage,
}: {
    partners: PartnerRow[];
    canManage: boolean;
}) {
    const [creating, setCreating] = useState(false);

    return (
        <>
            <Head title="Data mitra" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading
                        title="Data mitra"
                        description="Pihak luar yang mengelola usaha di pesantren, mis. laundry. Mitra bukan pegawai."
                    />
                    {canManage && (
                        <Button type="button" onClick={() => setCreating(true)}>
                            <Plus />
                            Tambah mitra
                        </Button>
                    )}
                </div>

                {partners.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        {canManage
                            ? 'Belum ada mitra. Tambahkan lewat tombol Tambah mitra.'
                            : 'Belum ada mitra yang punya usaha di lembaga Anda.'}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {partners.map((partner) => (
                            <li key={partner.id}>
                                <Link
                                    href={`/mitra/${partner.id}`}
                                    className="flex flex-wrap items-start justify-between gap-3 p-4 hover:bg-muted/50"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <p
                                            className={
                                                'font-medium break-words ' +
                                                (partner.is_active
                                                    ? ''
                                                    : 'text-muted-foreground')
                                            }
                                        >
                                            {partner.name}
                                        </p>
                                        <p className="text-sm break-words text-muted-foreground">
                                            {partner.contact_name} ·{' '}
                                            {partner.phone}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        {!partner.is_active && (
                                            <Badge variant="outline">
                                                Nonaktif
                                            </Badge>
                                        )}
                                        {partner.units
                                            .filter((unit) => unit.is_active)
                                            .map((unit) => (
                                                <Badge
                                                    key={unit.id}
                                                    variant="secondary"
                                                    className="whitespace-normal"
                                                >
                                                    {unit.kind_label} ·{' '}
                                                    {unit.organization}
                                                </Badge>
                                            ))}
                                        {partner.is_active &&
                                            !partner.units.some(
                                                (unit) => unit.is_active,
                                            ) && (
                                                <Badge variant="outline">
                                                    Belum ada tempat usaha aktif
                                                </Badge>
                                            )}
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {canManage && (
                <FormDialog
                    open={creating}
                    onOpenChange={setCreating}
                    title="Tambah mitra"
                    wide
                    description="Rekening ini menjadi tujuan pembayaran hak mitra. Pastikan sudah benar."
                >
                    <PartnerForm
                        action="/mitra"
                        method="post"
                        errorBag="create"
                        submitLabel="Tambah"
                        onDone={() => setCreating(false)}
                    />
                </FormDialog>
            )}
        </>
    );
}
