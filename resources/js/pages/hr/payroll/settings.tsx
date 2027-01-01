import { Form, Head, Link } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import type { RulesData, TargetOptions } from '@/components/core/scoped-rules';
import {
    EnforcedCheckbox,
    RuleDialog,
    RulesPanel,
    TargetFields,
} from '@/components/core/scoped-rules';
import InputError from '@/components/input-error';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/native-select';

type Option = { value: string; label: string };

type PayComponent = {
    id: string;
    code: string;
    name: string;
    kind: 'PENDAPATAN' | 'POTONGAN';
    kind_label: string;
    basis: 'TETAP' | 'PER_HARI_HADIR' | 'MENURUT_JABATAN';
    basis_label: string;
    is_active: boolean;
    /** Jumlah pegawai yang punya nominal komponen ini (komponen per pegawai). */
    employees: number;
    /** Tarif jabatan (hanya komponen Menurut jabatan). */
    rates: PositionRate[];
};

type PositionRate = {
    id: string;
    position_id: string;
    organization_id: string | null;
    position: string;
    organization: string | null;
    amount: number;
};

type Props = {
    components: PayComponent[];
    kinds: Option[];
    bases: Option[];
    positions: Option[];
    organizations: Option[];
    teachingPay: RulesData;
    deduction: RulesData;
    targets: TargetOptions;
};

const rupiah = new Intl.NumberFormat('id-ID');

const BASE_URL = '/pegawai/gaji/komponen';

const TABS = ['komponen', 'honor', 'potongan'] as const;

/**
 * Pengaturan gaji (PRD-001 §16, HR-5a): komponen gaji yayasan. Nominal per pegawai diisi di detail
 * pegawai. Hanya Admin SDM / Admin Yayasan; server tetap memeriksa ulang.
 */
export default function PayrollSettings({
    components,
    kinds,
    bases,
    positions,
    organizations,
    teachingPay,
    deduction,
    targets,
}: Props) {
    const [tab, setTab] = usePageTab(TABS, 'komponen');
    const [creating, setCreating] = useState(false);

    return (
        <>
            <Head title="Pengaturan gaji" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <Heading
                    title="Pengaturan gaji"
                    description="Komponen gaji yayasan. Komponen Menurut jabatan memakai tarif jabatan di bawah; komponen lain diisi per pegawai di menu Gaji pegawai. Perhitungan pajak & pembayaran tetap di Keuangan."
                />

                <Link
                    href="/pegawai/gaji"
                    className="self-start text-sm font-medium underline underline-offset-4"
                >
                    Buka Gaji pegawai →
                </Link>

                <PageTabs
                    label="Bagian pengaturan gaji"
                    tabs={[
                        { value: 'komponen', label: 'Komponen gaji' },
                        { value: 'honor', label: 'Honor mengajar' },
                        { value: 'potongan', label: 'Potongan presensi' },
                    ]}
                    value={tab}
                    onChange={setTab}
                />

                {tab === 'komponen' && (
                    <div className="space-y-3">
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                            <Button
                                type="button"
                                onClick={() => setCreating(true)}
                            >
                                <Plus />
                                Tambah komponen
                            </Button>
                        </div>
                        <section
                            aria-label="Daftar komponen gaji"
                            className="rounded-xl border"
                        >
                            {components.length === 0 ? (
                                <p className="p-4 text-sm text-muted-foreground">
                                    Belum ada komponen gaji. Tambahkan yang
                                    pertama lewat tombol Tambah komponen.
                                </p>
                            ) : (
                                <ul className="divide-y">
                                    {components.map((component) => (
                                        <ComponentRow
                                            key={component.id}
                                            component={component}
                                            positions={positions}
                                            organizations={organizations}
                                        />
                                    ))}
                                </ul>
                            )}
                        </section>

                        <FormDialog
                            open={creating}
                            onOpenChange={setCreating}
                            title="Tambah komponen gaji"
                        >
                            <CreateForm
                                kinds={kinds}
                                bases={bases}
                                onDone={() => setCreating(false)}
                            />
                        </FormDialog>
                    </div>
                )}

                {tab === 'honor' && (
                    <TeachingPaySection data={teachingPay} targets={targets} />
                )}
                {tab === 'potongan' && (
                    <DeductionSection data={deduction} targets={targets} />
                )}
            </div>
        </>
    );
}

function CreateForm({
    kinds,
    bases,
    onDone,
}: {
    kinds: Option[];
    bases: Option[];
    onDone: () => void;
}) {
    return (
        <Form
            action={BASE_URL}
            method="post"
            errorBag="create"
            resetOnSuccess
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-1.5">
                        <Label htmlFor="pay-code">Kode</Label>
                        <Input
                            id="pay-code"
                            name="code"
                            placeholder="mis. TUNJ-KELUARGA"
                            maxLength={30}
                            className="uppercase"
                            required
                        />
                        <p className="text-xs text-muted-foreground">
                            Huruf, angka, dan tanda &quot;-&quot;. Kode tidak
                            bisa diubah setelah disimpan.
                        </p>
                        <InputError message={errors.code} />
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="pay-name">Nama</Label>
                        <Input
                            id="pay-name"
                            name="name"
                            placeholder="mis. Tunjangan keluarga"
                            maxLength={100}
                            required
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="pay-kind">Jenis</Label>
                        <select
                            id="pay-kind"
                            name="kind"
                            className={selectClass}
                            defaultValue="PENDAPATAN"
                        >
                            {kinds.map((kind) => (
                                <option key={kind.value} value={kind.value}>
                                    {kind.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.kind} />
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="pay-basis">Cara hitung</Label>
                        <select
                            id="pay-basis"
                            name="basis"
                            className={selectClass}
                            defaultValue="TETAP"
                        >
                            {bases.map((basis) => (
                                <option key={basis.value} value={basis.value}>
                                    {basis.label}
                                </option>
                            ))}
                        </select>
                        <p className="text-xs text-muted-foreground">
                            Per hari hadir = nominal × jumlah hari Hadir & Dinas
                            luar di rekap presensi bulan itu. Menurut jabatan =
                            nominal dari tarif jabatan yang sedang dipegang
                            pegawai (selain mengajar; honor mengajar diatur
                            lewat tarif JP). Jenis & cara hitung tidak bisa
                            diubah setelah disimpan.
                        </p>
                        <InputError message={errors.basis} />
                    </div>

                    <Button type="submit" disabled={processing}>
                        <Plus />
                        Tambah
                    </Button>
                </>
            )}
        </Form>
    );
}

function ComponentRow({
    component,
    positions,
    organizations,
}: {
    component: PayComponent;
    positions: Option[];
    organizations: Option[];
}) {
    const [editing, setEditing] = useState(false);
    const itemUrl = `${BASE_URL}/${component.id}`;

    return (
        <li className="space-y-3 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0 space-y-1">
                    <p
                        className={
                            'font-medium break-words ' +
                            (component.is_active ? '' : 'text-muted-foreground')
                        }
                    >
                        {component.name}
                    </p>
                    <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                        <span className="font-mono">{component.code}</span>
                        <Badge
                            variant={
                                component.kind === 'POTONGAN'
                                    ? 'outline'
                                    : 'secondary'
                            }
                        >
                            {component.kind_label}
                        </Badge>
                        <Badge variant="outline">{component.basis_label}</Badge>
                        {!component.is_active && (
                            <Badge variant="outline">Nonaktif</Badge>
                        )}
                        <span>
                            {component.basis === 'MENURUT_JABATAN'
                                ? `${component.rates.length} tarif jabatan`
                                : `${component.employees} pegawai`}
                        </span>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setEditing(true)}
                    >
                        <Pencil />
                        Ubah nama
                    </Button>
                    <ConfirmAction
                        trigger={
                            <Button type="button" variant="outline" size="sm">
                                {component.is_active
                                    ? 'Nonaktifkan'
                                    : 'Aktifkan kembali'}
                            </Button>
                        }
                        title={
                            component.is_active
                                ? `Nonaktifkan ${component.name}?`
                                : `Aktifkan kembali ${component.name}?`
                        }
                        description={
                            component.is_active
                                ? 'Komponen tidak bisa diisi dan tidak ikut rekap gaji baru. Nominal & tarif yang sudah tercatat tetap tersimpan.'
                                : 'Komponen bisa diisi lagi dan ikut rekap gaji berikutnya.'
                        }
                        action={`${itemUrl}/${component.is_active ? 'nonaktifkan' : 'aktifkan'}`}
                        confirmLabel={
                            component.is_active
                                ? 'Ya, nonaktifkan'
                                : 'Aktifkan kembali'
                        }
                        destructive={component.is_active}
                        errorBag={`status-${component.id}`}
                    />
                </div>
            </div>

            <FormDialog
                open={editing}
                onOpenChange={setEditing}
                title={`Ubah nama ${component.name}`}
                description="Kode, jenis, dan cara hitung tidak bisa diubah."
            >
                <Form
                    action={itemUrl}
                    method="patch"
                    errorBag={`rename-${component.id}`}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setEditing(false)}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`rename-${component.id}`}>
                                    Nama baru
                                </Label>
                                <Input
                                    id={`rename-${component.id}`}
                                    name="name"
                                    defaultValue={component.name}
                                    maxLength={100}
                                    required
                                    autoFocus
                                />
                                <InputError
                                    message={errors.name ?? errors.form}
                                />
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={processing}>
                                    Simpan
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditing(false)}
                                >
                                    Batal
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>

            {component.basis === 'MENURUT_JABATAN' && (
                <RateEditor
                    component={component}
                    positions={positions}
                    organizations={organizations}
                />
            )}
        </li>
    );
}

/**
 * Tarif komponen Menurut jabatan (HR-5a-2). Tarif lembaga tertentu didahulukan daripada tarif
 * "semua lembaga". Menyimpan jabatan × lembaga yang sudah ada = mengubah nominalnya.
 */
function RateEditor({
    component,
    positions,
    organizations,
}: {
    component: PayComponent;
    positions: Option[];
    organizations: Option[];
}) {
    const baseUrl = `${BASE_URL}/${component.id}/tarif`;
    const [adding, setAdding] = useState(false);

    return (
        <div className="space-y-3 rounded-lg border bg-muted/20 p-3">
            <p className="text-sm font-medium">Tarif jabatan</p>
            {component.rates.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada tarif. Pegawai belum menerima komponen ini.
                </p>
            ) : (
                <ul className="divide-y rounded-md border bg-card">
                    {component.rates.map((rate) => (
                        <li
                            key={rate.id}
                            className="flex flex-wrap items-center justify-between gap-2 p-2 text-sm"
                        >
                            <span className="min-w-0 break-words">
                                {rate.position}
                                <span className="text-muted-foreground">
                                    {' · '}
                                    {rate.organization ?? 'Semua lembaga'}
                                </span>
                            </span>
                            <span className="flex items-center gap-2">
                                <span className="font-medium tabular-nums">
                                    Rp {rupiah.format(rate.amount)}
                                </span>
                                {component.is_active && (
                                    <ConfirmAction
                                        trigger={
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Hapus tarif ${rate.position}`}
                                            >
                                                <Trash2 />
                                            </Button>
                                        }
                                        title={`Hapus tarif ${rate.position}?`}
                                        description={`${rate.organization ?? 'Semua lembaga'} · Rp ${rupiah.format(rate.amount)}`}
                                        action={`${baseUrl}/${rate.id}`}
                                        method="delete"
                                        confirmLabel="Hapus tarif"
                                        errorBag={`rate-remove-${rate.id}`}
                                    />
                                )}
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            {component.is_active && (
                <>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setAdding(true)}
                    >
                        <Plus />
                        Tambah tarif
                    </Button>
                    <FormDialog
                        open={adding}
                        onOpenChange={setAdding}
                        title={`Tambah tarif ${component.name}`}
                    >
                        <Form
                            action={baseUrl}
                            method="post"
                            errorBag={`rate-${component.id}`}
                            resetOnSuccess={['amount']}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setAdding(false)}
                            className="grid gap-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor={`rate-position-${component.id}`}
                                            className="text-xs"
                                        >
                                            Jabatan
                                        </Label>
                                        <select
                                            id={`rate-position-${component.id}`}
                                            name="position_id"
                                            className={selectClass}
                                            defaultValue=""
                                            required
                                        >
                                            <option value="" disabled>
                                                Pilih jabatan
                                            </option>
                                            {positions.map((position) => (
                                                <option
                                                    key={position.value}
                                                    value={position.value}
                                                >
                                                    {position.label}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={errors.position_id}
                                        />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor={`rate-org-${component.id}`}
                                            className="text-xs"
                                        >
                                            Lembaga
                                        </Label>
                                        <select
                                            id={`rate-org-${component.id}`}
                                            name="organization_id"
                                            className={selectClass}
                                            defaultValue=""
                                        >
                                            <option value="">
                                                Semua lembaga
                                            </option>
                                            {organizations.map(
                                                (organization) => (
                                                    <option
                                                        key={organization.value}
                                                        value={
                                                            organization.value
                                                        }
                                                    >
                                                        {organization.label}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                        <InputError
                                            message={errors.organization_id}
                                        />
                                    </div>
                                    <div className="grid gap-1">
                                        <Label
                                            htmlFor={`rate-amount-${component.id}`}
                                            className="text-xs"
                                        >
                                            Nominal / bulan
                                        </Label>
                                        <Input
                                            id={`rate-amount-${component.id}`}
                                            name="amount"
                                            inputMode="numeric"
                                            placeholder="1.000.000"
                                            maxLength={20}
                                            required
                                        />
                                        <InputError message={errors.amount} />
                                    </div>
                                    <InputError message={errors.form} />
                                    <p className="text-xs text-muted-foreground">
                                        Jabatan × lembaga yang sudah punya tarif
                                        akan diganti nominalnya.
                                    </p>
                                    <Button type="submit" disabled={processing}>
                                        Simpan tarif
                                    </Button>
                                </>
                            )}
                        </Form>
                    </FormDialog>
                </>
            )}
        </div>
    );
}

/**
 * Honor mengajar per JP (HR-5b, OD-HR-11): jam mati / jam hidup, menit per JP, tarif — se-yayasan lalu
 * bisa ditimpa per jenjang atau lembaga.
 */
function TeachingPaySection({
    data,
    targets,
}: {
    data: RulesData;
    targets: TargetOptions;
}) {
    return (
        <section aria-label="Honor mengajar" className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <Heading
                    variant="small"
                    title="Honor mengajar (JP)"
                    description="Untuk pegawai yang jenis pegawai atau status kepegawaiannya dicentang “Menerima honor per JP” di Katalog SDM. Jam mati = JP per minggu dari jadwal × tarif. Jam hidup = JP yang terlaksana sebulan penuh (mengajar + menggantikan) × tarif. JP = durasi pelajaran ÷ menit per JP."
                />
                <RuleDialog label="Atur honor mengajar">
                    {(close) => (
                        <Form
                            action="/pegawai/gaji/honor-jp"
                            method="post"
                            errorBag="teachingPay"
                            options={{ preserveScroll: true }}
                            onSuccess={close}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <TargetFields
                                        idPrefix="tp"
                                        options={targets}
                                        errors={errors}
                                    />
                                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-3">
                                        <div className="grid content-start gap-1.5">
                                            <Label htmlFor="tp-mode">
                                                Cara hitung
                                            </Label>
                                            <select
                                                id="tp-mode"
                                                name="mode"
                                                className={selectClass}
                                                defaultValue="JAM_MATI"
                                            >
                                                <option value="JAM_MATI">
                                                    Jam mati
                                                </option>
                                                <option value="JAM_HIDUP">
                                                    Jam hidup
                                                </option>
                                            </select>
                                            <InputError message={errors.mode} />
                                        </div>
                                        <div className="grid content-start gap-1.5">
                                            <Label htmlFor="tp-minutes">
                                                Menit per JP
                                            </Label>
                                            <Input
                                                id="tp-minutes"
                                                name="minutes"
                                                type="number"
                                                min={10}
                                                max={120}
                                                defaultValue={45}
                                                required
                                            />
                                            <InputError
                                                message={errors.minutes}
                                            />
                                        </div>
                                        <div className="grid content-start gap-1.5">
                                            <Label htmlFor="tp-rate">
                                                Tarif per JP
                                            </Label>
                                            <Input
                                                id="tp-rate"
                                                name="rate"
                                                inputMode="numeric"
                                                placeholder="30.000"
                                                maxLength={20}
                                                required
                                            />
                                            <InputError message={errors.rate} />
                                        </div>
                                    </div>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="tp-period">
                                            Honor saat jadwal khusus (mis.
                                            Ramadan)
                                        </Label>
                                        <select
                                            id="tp-period"
                                            name="period"
                                            className={selectClass}
                                            defaultValue="TETAP"
                                        >
                                            <option value="TETAP">
                                                Tetap, menurut jadwal reguler
                                            </option>
                                            <option value="IKUT">
                                                Ikut jadwal khusus
                                            </option>
                                        </select>
                                        <p className="text-xs text-muted-foreground">
                                            Tetap: jam yang dipendekkan tidak
                                            mengurangi JP. Ikut: JP dihitung
                                            dari jadwal khusus, jadi honor bisa
                                            turun. Jam mati memakai jadwal yang
                                            berlaku di akhir bulan.
                                        </p>
                                        <InputError message={errors.period} />
                                    </div>
                                    <InputError message={errors.form} />
                                    <EnforcedCheckbox text="Kunci: lembaga di bawahnya tidak bisa memakai aturan lain." />
                                    <Button type="submit" disabled={processing}>
                                        Simpan honor mengajar
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </RuleDialog>
            </div>
            <RulesPanel
                data={data}
                emptyText="Belum ada pengaturan. Semua lembaga: jam mati, 45 menit per JP, tarif Rp 0 (honor JP belum dihitung)."
                usageTitle="Honor mengajar yang berlaku di tiap lembaga"
            />
        </section>
    );
}

/**
 * Potongan presensi (HR-5b): per hari Alpa, per kali Terlambat, per kali Pulang cepat — menurut lembaga
 * penempatan utama.
 */
function DeductionSection({
    data,
    targets,
}: {
    data: RulesData;
    targets: TargetOptions;
}) {
    return (
        <section aria-label="Potongan presensi" className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <Heading
                    variant="small"
                    title="Potongan presensi"
                    description="Dihitung dari rekap presensi pegawai bulan itu, menurut lembaga penempatan utama. Sakit, Izin, Dinas luar, dan Cuti tidak dipotong. Hari yang belum diisi tidak dipotong, tetapi diperingatkan."
                />
                <RuleDialog label="Atur potongan presensi">
                    {(close) => (
                        <Form
                            action="/pegawai/gaji/potongan-presensi"
                            method="post"
                            errorBag="deduction"
                            options={{ preserveScroll: true }}
                            onSuccess={close}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <TargetFields
                                        idPrefix="dd"
                                        options={targets}
                                        errors={errors}
                                    />
                                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-3">
                                        {(
                                            [
                                                ['absent', 'Per hari Alpa'],
                                                ['late', 'Per kali Terlambat'],
                                                [
                                                    'early',
                                                    'Per kali Pulang cepat',
                                                ],
                                            ] as const
                                        ).map(([name, label]) => (
                                            <div
                                                key={name}
                                                className="grid content-start gap-1.5"
                                            >
                                                <Label htmlFor={`dd-${name}`}>
                                                    {label}
                                                </Label>
                                                <Input
                                                    id={`dd-${name}`}
                                                    name={name}
                                                    inputMode="numeric"
                                                    placeholder="0"
                                                    defaultValue="0"
                                                    maxLength={20}
                                                    required
                                                />
                                                <InputError
                                                    message={errors[name]}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                    <InputError message={errors.form} />
                                    <EnforcedCheckbox text="Kunci: lembaga di bawahnya tidak bisa memakai aturan lain." />
                                    <Button type="submit" disabled={processing}>
                                        Simpan potongan presensi
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </RuleDialog>
            </div>
            <RulesPanel
                data={data}
                emptyText="Belum ada pengaturan. Semua lembaga tanpa potongan presensi."
                usageTitle="Potongan presensi yang berlaku di tiap lembaga"
            />
        </section>
    );
}
