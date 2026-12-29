import { Form, Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import type { StudentHit } from '@/components/finance/student-search';
import { StudentSearch } from '@/components/finance/student-search';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Pager } from '@/components/laundry/list-controls';
import { OptionSelect } from '@/components/laundry/option-select';
import type { Option } from '@/components/laundry/option-select';
import { selectClass } from '@/components/native-select';
import {
    ComplaintBadge,
    Quote,
    TextAreaField,
} from '@/components/partner/complaint-parts';
import type { ComplaintStatus } from '@/components/partner/complaint-parts';
import { formatDate } from '@/components/partner/settlement-parts';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Row = {
    id: string;
    partner: string;
    organization: string;
    kind_label: string;
    source_label: string;
    reporter: string;
    student: string | null;
    body: string;
    status: ComplaintStatus;
    status_label: string;
    created_on: string;
    reject_reason: string | null;
    response: string | null;
    responded_on: string | null;
    is_own: boolean;
    can_manage: boolean;
};

type Props = {
    complaints: {
        rows: Row[];
        total: number;
        page: number;
        last_page: number;
    };
    filters: { partner: string | null; status: string | null };
    options: { partners: Option[]; statuses: Option[]; units: Option[] };
    /** Hanya untuk yang menangani komplain. */
    summary: {
        months: string[];
        rows: {
            partner_id: string;
            partner: string;
            counts: number[];
            total: number;
        }[];
    } | null;
    bodyMax: number;
};

/** Mitra → Komplain mitra (PRD-015 §8a, MT-3). */
export default function Complaints({
    complaints,
    filters,
    options,
    summary,
    bodyMax,
}: Props) {
    const [creating, setCreating] = useState(false);
    const visit = (overrides: Record<string, string | number | null>) => {
        const query: Record<string, string | number | null> = {
            mitra: filters.partner,
            status: filters.status,
            ...overrides,
        };

        router.get(
            '/mitra/komplain',
            Object.fromEntries(
                Object.entries(query).filter(([, value]) => value),
            ),
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Komplain mitra" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading
                        title="Komplain mitra"
                        description={
                            summary
                                ? 'Periksa dulu, lalu teruskan ke mitra atau tolak. Mitra tidak melihat nama pelapor.'
                                : 'Komplain yang Anda catat. Pesantren memeriksa dulu sebelum meneruskannya ke mitra.'
                        }
                    />
                    {options.units.length > 0 && (
                        <Button type="button" onClick={() => setCreating(true)}>
                            <Plus />
                            Catat komplain
                        </Button>
                    )}
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    {options.partners.length > 0 && (
                        <OptionSelect
                            id="mitra"
                            label="Mitra"
                            value={filters.partner}
                            options={options.partners}
                            all="Semua mitra"
                            onChange={(value) => visit({ mitra: value })}
                        />
                    )}
                    <OptionSelect
                        id="status"
                        label="Status"
                        value={filters.status}
                        options={options.statuses}
                        all="Semua status"
                        onChange={(value) => visit({ status: value })}
                    />
                </div>

                {complaints.rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        {filters.partner || filters.status
                            ? 'Tidak ada komplain dengan saringan ini.'
                            : 'Belum ada komplain.'}
                    </p>
                ) : (
                    <ul className="space-y-3">
                        {complaints.rows.map((row) => (
                            <ComplaintItem key={row.id} row={row} />
                        ))}
                    </ul>
                )}
                <Pager
                    page={complaints.page}
                    lastPage={complaints.last_page}
                    onChange={(page) => visit({ halaman: page })}
                />

                {summary && summary.rows.length > 0 && (
                    <section
                        aria-labelledby="summary-title"
                        className="space-y-3"
                    >
                        <h2 id="summary-title" className="font-medium">
                            Jumlah komplain enam bulan terakhir
                        </h2>
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-xs whitespace-nowrap text-muted-foreground">
                                        <th className="p-3 text-left font-medium">
                                            Mitra
                                        </th>
                                        {summary.months.map((month) => (
                                            <th
                                                key={month}
                                                className="p-3 text-right font-medium"
                                            >
                                                {new Date(
                                                    `${month}T00:00:00`,
                                                ).toLocaleDateString('id-ID', {
                                                    month: 'short',
                                                    year: '2-digit',
                                                })}
                                            </th>
                                        ))}
                                        <th className="p-3 text-right font-medium">
                                            Jumlah
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {summary.rows.map((row) => (
                                        <tr key={row.partner_id}>
                                            <th
                                                scope="row"
                                                className="min-w-36 p-3 text-left font-medium"
                                            >
                                                {row.partner}
                                            </th>
                                            {row.counts.map((count, index) => (
                                                <td
                                                    key={summary.months[index]}
                                                    className="p-3 text-right tabular-nums"
                                                >
                                                    {count || '–'}
                                                </td>
                                            ))}
                                            <td className="p-3 text-right font-semibold tabular-nums">
                                                {row.total}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Komplain yang ditolak tidak dihitung.
                        </p>
                    </section>
                )}
            </div>

            <FormDialog
                open={creating}
                onOpenChange={setCreating}
                title="Catat komplain"
                description="Pilih mitra, lalu tulis masalahnya."
            >
                <ComplaintForm
                    units={options.units}
                    bodyMax={bodyMax}
                    onDone={() => setCreating(false)}
                />
            </FormDialog>
        </>
    );
}

function ComplaintItem({ row }: { row: Row }) {
    const base = `/mitra/komplain/${row.id}`;
    const closable = row.status === 'DITERUSKAN' || row.status === 'DITANGGAPI';

    return (
        <li className="space-y-3 rounded-xl border p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-medium break-words">{row.partner}</p>
                    <p className="text-sm break-words text-muted-foreground">
                        {[
                            row.kind_label,
                            row.organization,
                            formatDate(row.created_on),
                        ].join(' · ')}
                    </p>
                    <p className="text-sm break-words text-muted-foreground">
                        {row.source_label}: {row.is_own ? 'Anda' : row.reporter}
                        {row.student && ` · Santri: ${row.student}`}
                    </p>
                </div>
                <ComplaintBadge status={row.status} label={row.status_label} />
            </div>
            <Quote>{row.body}</Quote>
            {row.response && (
                <Quote title="Tanggapan mitra" date={row.responded_on}>
                    {row.response}
                </Quote>
            )}
            {row.reject_reason && (
                <p className="text-sm break-words text-destructive">
                    Ditolak: {row.reject_reason}
                </p>
            )}
            {row.can_manage && (row.status === 'BARU' || closable) && (
                <div className="flex flex-wrap gap-2">
                    {row.status === 'BARU' && (
                        <>
                            <ConfirmAction
                                trigger={
                                    <Button type="button" size="sm">
                                        Teruskan ke mitra
                                    </Button>
                                }
                                title="Teruskan komplain ini?"
                                description="Mitra akan membaca uraiannya apa adanya, beserta nama santri terkait bila diisi. Nama pelapor tidak ditampilkan."
                                action={`${base}/teruskan`}
                                confirmLabel="Teruskan"
                                destructive={false}
                                errorBag={`forward-${row.id}`}
                            />
                            <ConfirmAction
                                trigger={
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                    >
                                        Tolak
                                    </Button>
                                }
                                title="Tolak komplain ini?"
                                description="Pelapor akan melihat alasannya. Mitra tidak melihat komplain ini."
                                action={`${base}/tolak`}
                                confirmLabel="Tolak"
                                reason={{
                                    label: 'Alasan',
                                    max: 200,
                                    required: true,
                                }}
                                errorBag={`reject-${row.id}`}
                            />
                        </>
                    )}
                    {closable && (
                        <ConfirmAction
                            trigger={
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                >
                                    {row.status === 'DITANGGAPI'
                                        ? 'Tutup komplain'
                                        : 'Tutup tanpa tanggapan'}
                                </Button>
                            }
                            title="Tutup komplain ini?"
                            description={
                                row.status === 'DITANGGAPI'
                                    ? 'Komplain dianggap selesai.'
                                    : 'Mitra belum menanggapi. Sesudah ditutup, mitra tidak bisa menanggapinya lagi.'
                            }
                            action={`${base}/tutup`}
                            confirmLabel="Tutup"
                            destructive={false}
                            errorBag={`close-${row.id}`}
                        />
                    )}
                </div>
            )}
        </li>
    );
}

function ComplaintForm({
    units,
    bodyMax,
    onDone,
}: {
    units: Option[];
    bodyMax: number;
    onDone: () => void;
}) {
    const [unit, setUnit] = useState(units.length === 1 ? units[0].value : '');
    const [student, setStudent] = useState<StudentHit | null>(null);
    const [onBehalf, setOnBehalf] = useState(false);

    return (
        <Form
            action="/mitra/komplain"
            method="post"
            errorBag="create"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-1.5">
                        <Label htmlFor="unit">Mitra</Label>
                        <select
                            id="unit"
                            name="unit"
                            className={selectClass}
                            value={unit}
                            required
                            onChange={(event) => {
                                setUnit(event.target.value);
                                setStudent(null);
                            }}
                        >
                            <option value="" disabled>
                                Pilih mitra
                            </option>
                            {units.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.unit} />
                    </div>
                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            name="on_behalf"
                            value="1"
                            className="mt-0.5 size-4"
                            checked={onBehalf}
                            onChange={(event) =>
                                setOnBehalf(event.target.checked)
                            }
                        />
                        Disampaikan santri (dicatat atas namanya)
                    </label>
                    <input
                        type="hidden"
                        name="student"
                        value={student?.enrollment_id ?? ''}
                    />
                    {student ? (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3 text-sm">
                            <span className="break-words">
                                Santri terkait: <strong>{student.name}</strong>
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setStudent(null)}
                            >
                                Ganti
                            </Button>
                        </div>
                    ) : (
                        unit && (
                            <div className="space-y-1.5">
                                <StudentSearch
                                    key={unit}
                                    id="complaint-student"
                                    url="/mitra/komplain/cari-santri"
                                    organizationId={unit}
                                    onSelect={setStudent}
                                />
                                <p className="text-xs text-muted-foreground">
                                    {onBehalf
                                        ? 'Wajib: pilih santri yang menyampaikan.'
                                        : 'Santri terkait, boleh dikosongkan. Namanya akan terlihat oleh mitra.'}
                                </p>
                            </div>
                        )
                    )}
                    <InputError message={errors.student} />
                    <TextAreaField
                        id="body"
                        name="body"
                        label="Uraian"
                        max={bodyMax}
                        hint="Mitra membaca uraian ini apa adanya. Jangan tulis nama pelapor."
                        error={errors.body}
                    />
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing}>
                            Simpan
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
