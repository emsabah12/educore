import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { PartnerAccounts } from '@/components/partner/partner-accounts';
import { PartnerForm } from '@/components/partner/partner-form';
import type { PartnerFields } from '@/components/partner/partner-form';
import type { PartnerMemberRow } from '@/components/partner/partner-members';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Option = { value: string; label: string };

type Unit = {
    id: string;
    kind: string;
    kind_label: string;
    organization: string;
    is_active: boolean;
};

type Partner = PartnerFields & { id: string; is_active: boolean };

type Props = {
    partner: Partner;
    units: Unit[];
    canManage: boolean;
    /** Akun mitra: hanya Admin Yayasan (§6.2). */
    canManageAccounts: boolean;
    members: PartnerMemberRow[];
    roles: Option[];
    kinds: Option[];
    organizations: Option[];
};

/**
 * Detail mitra (PRD-015 MT-1a): data usaha & rekening, tempat usaha per lembaga. Nomor rekening sudah disamarkan
 * server bagi yang hanya boleh melihat.
 */
export default function PartnerShow({
    partner,
    units,
    canManage,
    canManageAccounts,
    members,
    roles,
    kinds,
    organizations,
}: Props) {
    const [editing, setEditing] = useState(false);
    const [addingUnit, setAddingUnit] = useState(false);
    const url = `/mitra/${partner.id}`;
    const details: [string, string | null][] = [
        ['Penanggung jawab', partner.contact_name],
        ['Nomor HP', partner.phone],
        ['Email', partner.email],
        ['Alamat', partner.address],
        ['Bank', partner.bank_name],
        ['Nomor rekening', partner.account_number],
        ['Pemilik rekening', partner.account_holder],
        ['Catatan', partner.note],
    ];

    return (
        <>
            <Head title={partner.name} />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href="/mitra"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke data mitra
                </Link>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                            <h1 className="text-2xl font-semibold break-words">
                                {partner.name}
                            </h1>
                            <Badge
                                variant={
                                    partner.is_active ? 'secondary' : 'outline'
                                }
                            >
                                {partner.is_active ? 'Aktif' : 'Nonaktif'}
                            </Badge>
                        </div>
                        {canManage && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditing(true)}
                                >
                                    <Pencil />
                                    Ubah
                                </Button>
                                <ConfirmAction
                                    key={String(partner.is_active)}
                                    trigger={
                                        <Button type="button" variant="outline">
                                            {partner.is_active
                                                ? 'Nonaktifkan'
                                                : 'Aktifkan kembali'}
                                        </Button>
                                    }
                                    title={
                                        partner.is_active
                                            ? `Nonaktifkan ${partner.name}?`
                                            : `Aktifkan kembali ${partner.name}?`
                                    }
                                    description={
                                        partner.is_active
                                            ? 'Mitra ini tidak bisa dipilih lagi untuk semua usahanya. Data dan riwayatnya tetap tersimpan.'
                                            : 'Mitra ini bisa dipilih lagi untuk tempat usahanya yang aktif.'
                                    }
                                    action={`${url}/${partner.is_active ? 'nonaktifkan' : 'aktifkan'}`}
                                    confirmLabel={
                                        partner.is_active
                                            ? 'Ya, nonaktifkan'
                                            : 'Aktifkan'
                                    }
                                    destructive={partner.is_active}
                                    errorBag="partner-status"
                                />
                            </div>
                        )}
                    </div>

                    <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {details.map(([label, value]) => (
                            <div key={label} className="min-w-0">
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="text-sm break-words">
                                    {value ?? '–'}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section
                    aria-labelledby="units-title"
                    className="rounded-xl border"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                        <div>
                            <h2 id="units-title" className="font-medium">
                                Tempat usaha
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Tarif, tagihan, dan pembayaran hak mitra
                                mengikuti lembaga ini.
                            </p>
                        </div>
                        {canManage && partner.is_active && (
                            <Button
                                type="button"
                                onClick={() => setAddingUnit(true)}
                            >
                                <Plus />
                                Tambah tempat usaha
                            </Button>
                        )}
                    </div>
                    {units.length === 0 ? (
                        <p className="p-4 text-sm text-muted-foreground">
                            Belum ada tempat usaha.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {units.map((unit) => (
                                <li
                                    key={unit.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <p
                                            className={
                                                'font-medium break-words ' +
                                                (unit.is_active
                                                    ? ''
                                                    : 'text-muted-foreground')
                                            }
                                        >
                                            {unit.organization}
                                        </p>
                                        <div className="flex flex-wrap items-center gap-1.5 text-sm text-muted-foreground">
                                            {unit.kind_label}
                                            {!unit.is_active && (
                                                <Badge variant="outline">
                                                    Nonaktif
                                                </Badge>
                                            )}
                                        </div>
                                    </div>
                                    {canManage &&
                                        (unit.is_active ||
                                            partner.is_active) && (
                                            <ConfirmAction
                                                key={String(unit.is_active)}
                                                trigger={
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                    >
                                                        {unit.is_active
                                                            ? 'Nonaktifkan'
                                                            : 'Aktifkan kembali'}
                                                    </Button>
                                                }
                                                title={
                                                    unit.is_active
                                                        ? 'Nonaktifkan tempat usaha ini?'
                                                        : 'Aktifkan kembali tempat usaha ini?'
                                                }
                                                description={
                                                    unit.is_active
                                                        ? `${partner.name} tidak bisa dipilih lagi untuk ${unit.kind_label} di ${unit.organization}.`
                                                        : `${partner.name} bisa dipilih lagi untuk ${unit.kind_label} di ${unit.organization}.`
                                                }
                                                action={`${url}/usaha/${unit.id}/${unit.is_active ? 'nonaktifkan' : 'aktifkan'}`}
                                                confirmLabel={
                                                    unit.is_active
                                                        ? 'Ya, nonaktifkan'
                                                        : 'Aktifkan'
                                                }
                                                destructive={unit.is_active}
                                                errorBag={`unit-status-${unit.id}`}
                                            />
                                        )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {canManageAccounts && (
                    <PartnerAccounts
                        partner={partner}
                        members={members}
                        roles={roles}
                    />
                )}
            </div>

            {canManage && (
                <>
                    <FormDialog
                        open={editing}
                        onOpenChange={setEditing}
                        title={`Ubah ${partner.name}`}
                        wide
                        description="Rekening ini menjadi tujuan pembayaran hak mitra. Perubahannya tercatat di log audit."
                    >
                        <PartnerForm
                            action={url}
                            method="patch"
                            errorBag="edit"
                            partner={partner}
                            submitLabel="Simpan"
                            onDone={() => setEditing(false)}
                        />
                    </FormDialog>

                    <FormDialog
                        open={addingUnit}
                        onOpenChange={setAddingUnit}
                        title="Tambah tempat usaha"
                    >
                        <Form
                            action={`${url}/usaha`}
                            method="post"
                            errorBag="unit"
                            options={{ preserveScroll: true }}
                            onSuccess={() => setAddingUnit(false)}
                            className="space-y-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="unit-kind">
                                            Jenis usaha
                                        </Label>
                                        <select
                                            id="unit-kind"
                                            name="kind"
                                            className={selectClass}
                                        >
                                            {kinds.map((kind) => (
                                                <option
                                                    key={kind.value}
                                                    value={kind.value}
                                                >
                                                    {kind.label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.kind} />
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="unit-organization">
                                            Lembaga
                                        </Label>
                                        <select
                                            id="unit-organization"
                                            name="organization_id"
                                            className={selectClass}
                                            defaultValue=""
                                            required
                                        >
                                            <option value="" disabled>
                                                Pilih lembaga
                                            </option>
                                            {organizations.map((item) => (
                                                <option
                                                    key={item.value}
                                                    value={item.value}
                                                >
                                                    {item.label}
                                                </option>
                                            ))}
                                        </select>
                                        <p className="text-xs text-muted-foreground">
                                            Pilih lembaga yang menagih santri,
                                            mis. Kepesantrenan.
                                        </p>
                                        <InputError
                                            message={errors.organization_id}
                                        />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        <Plus />
                                        Tambah
                                    </Button>
                                </>
                            )}
                        </Form>
                    </FormDialog>
                </>
            )}
        </>
    );
}
