import { Form, Head, Link, router } from '@inertiajs/react';
import { FileUp, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { StudentHit } from '@/components/finance/student-search';
import { StudentSearch } from '@/components/finance/student-search';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/native-select';

type Option = { value: string; label: string };

type FeeTypeOption = Option & { monthly: boolean };

/** Rencana "terapkan ke tagihan yang sudah dibuat" dari server (FN-7a, PRD-003 §24.2). */
type ApplyPlan = {
    changes: {
        id: string;
        description: string;
        old_amount: number;
        new_amount: number;
        paid_amount: number;
        status: 'TERBUKA' | 'LUNAS';
    }[];
    skipped: { description: string; reason: string }[];
    difference: number;
};

const number = new Intl.NumberFormat('id-ID');
const formatRupiah = (amount: number) => `Rp ${number.format(amount)}`;
const monthFormat = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
});

function formatMonth(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return monthFormat.format(new Date(year, month - 1, 1));
}

type DiscountRow = {
    id: string;
    enrollment_id: string;
    name: string;
    nisn: string | null;
    student_number: string | null;
    class: string | null;
    active: boolean;
    fee_type: string;
    kind: 'PERSEN' | 'NOMINAL';
    value: number;
    label: string;
    reason: string;
    fee_type_id: string;
    monthly: boolean;
    /** Bulan mulai berlaku (YYYY-MM), null = seluruh tahun ajaran (FN-7a). */
    starts_month: string | null;
};

type Props = {
    organizations: Option[];
    organizationId: string | null;
    years: Option[];
    yearId: string | null;
    discounts: DiscountRow[];
    canManage: boolean;
    feeTypes: FeeTypeOption[];
    months: Option[];
    reasonMax: number;
};

/**
 * Potongan/beasiswa siswa (PRD-003 §4, FN-1b): per siswa × jenis biaya × tahun ajaran, persen atau
 * nominal, dengan alasan. Berlaku untuk tagihan yang dibuat sesudahnya, atau — bila dicentang — juga untuk
 * tagihan yang sudah dibuat sejak bulan mulai berlaku (FN-7a, §24.2). Server tetap memeriksa ulang.
 */
export default function Discounts({
    organizations,
    organizationId,
    years,
    yearId,
    discounts,
    canManage,
    feeTypes,
    months,
    reasonMax,
}: Props) {
    const [adding, setAdding] = useState(false);

    const visit = (params: Record<string, string>) =>
        router.get('/keuangan/potongan', params, {
            preserveScroll: true,
            preserveState: false,
        });

    return (
        <>
            <Head title="Potongan siswa" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <Heading
                    title="Potongan siswa"
                    description="Potongan atau beasiswa per siswa untuk satu jenis biaya dalam satu tahun ajaran. Berlaku untuk tagihan yang dibuat sesudahnya; tagihan yang sudah ada tidak berubah."
                />

                <div className="grid gap-3 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="disc-organization">Lembaga</Label>
                        <select
                            id="disc-organization"
                            className={selectClass}
                            value={organizationId ?? ''}
                            onChange={(event) =>
                                visit({ lembaga: event.target.value })
                            }
                        >
                            {organizations.map((organization) => (
                                <option
                                    key={organization.value}
                                    value={organization.value}
                                >
                                    {organization.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="disc-year">Tahun ajaran</Label>
                        <select
                            id="disc-year"
                            className={selectClass}
                            value={yearId ?? ''}
                            disabled={years.length === 0}
                            onChange={(event) =>
                                visit({
                                    lembaga: organizationId ?? '',
                                    tahun: event.target.value,
                                })
                            }
                        >
                            {years.map((year) => (
                                <option key={year.value} value={year.value}>
                                    {year.label}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                {yearId === null ? (
                    <Empty>
                        Kalender akademik lembaga ini belum punya tahun ajaran.
                    </Empty>
                ) : (
                    <>
                        {canManage &&
                            organizationId !== null &&
                            (feeTypes.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada jenis biaya aktif. Minta Admin
                                    Keuangan menambahkannya di Pengaturan
                                    keuangan.
                                </p>
                            ) : (
                                <>
                                    <div className="grid grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                                        <Button
                                            type="button"
                                            onClick={() => setAdding(true)}
                                        >
                                            <Plus />
                                            Tambah potongan
                                        </Button>
                                        {/* FN-12 (PRD-003 §27): impor banyak potongan sekaligus. */}
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={`/keuangan/potongan/impor?lembaga=${encodeURIComponent(organizationId)}&tahun=${encodeURIComponent(yearId)}`}
                                            >
                                                <FileUp />
                                                Impor potongan
                                            </Link>
                                        </Button>
                                    </div>
                                    <FormDialog
                                        open={adding}
                                        onOpenChange={setAdding}
                                        title="Tambah / ubah potongan"
                                        description="Siswa yang sudah punya potongan untuk jenis biaya yang sama akan diubah potongannya."
                                        wide
                                    >
                                        <AddForm
                                            organizationId={organizationId}
                                            yearId={yearId}
                                            feeTypes={feeTypes}
                                            months={months}
                                            reasonMax={reasonMax}
                                            onDone={() => setAdding(false)}
                                        />
                                    </FormDialog>
                                </>
                            ))}

                        {discounts.length === 0 ? (
                            <Empty>
                                Belum ada potongan di lembaga & tahun ajaran
                                ini.
                            </Empty>
                        ) : (
                            <ul className="divide-y rounded-xl border">
                                {discounts.map((discount) => (
                                    <DiscountItem
                                        key={discount.id}
                                        discount={discount}
                                        canManage={canManage}
                                    />
                                ))}
                            </ul>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

function DiscountItem({
    discount,
    canManage,
}: {
    discount: DiscountRow;
    canManage: boolean;
}) {
    const identity = [
        discount.class,
        discount.student_number ? `NIS ${discount.student_number}` : null,
        discount.nisn ? `NISN ${discount.nisn}` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <li className="space-y-2 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0 space-y-0.5">
                    <p className="font-medium break-words">
                        {discount.name}
                        {!discount.active && (
                            <Badge variant="outline" className="ml-2">
                                Tidak aktif di lembaga
                            </Badge>
                        )}
                    </p>
                    {identity && (
                        <p className="text-xs text-muted-foreground">
                            {identity}
                        </p>
                    )}
                    <p className="text-sm break-words">
                        {discount.fee_type}:{' '}
                        <span className="font-medium">{discount.label}</span>
                        {discount.starts_month && (
                            <span className="text-muted-foreground">
                                {' '}
                                mulai {formatMonth(discount.starts_month)}
                            </span>
                        )}{' '}
                        <span className="text-muted-foreground">
                            — {discount.reason}
                        </span>
                    </p>
                </div>
                {canManage && <RemoveDiscount discount={discount} />}
            </div>
        </li>
    );
}

function AddForm({
    organizationId,
    yearId,
    feeTypes,
    months,
    reasonMax,
    onDone,
}: {
    organizationId: string;
    yearId: string;
    feeTypes: FeeTypeOption[];
    months: Option[];
    reasonMax: number;
    onDone: () => void;
}) {
    const [student, setStudent] = useState<StudentHit | null>(null);
    const [kind, setKind] = useState<'PERSEN' | 'NOMINAL'>('PERSEN');
    const [feeTypeId, setFeeTypeId] = useState(feeTypes[0]?.value ?? '');
    const [value, setValue] = useState('');
    const [startsMonth, setStartsMonth] = useState(months[0]?.value ?? '');
    const [apply, setApply] = useState(false);
    const monthly =
        feeTypes.find((type) => type.value === feeTypeId)?.monthly ?? false;
    const previewParams =
        apply && student !== null && value.trim() !== ''
            ? {
                  organization_id: organizationId,
                  academic_year_id: yearId,
                  enrollment_id: student.enrollment_id,
                  fee_type_id: feeTypeId,
                  kind,
                  value: value.trim(),
                  starts_month: monthly ? startsMonth : '',
              }
            : null;

    return (
        <Form
            action="/keuangan/potongan"
            method="post"
            errorBag="addDiscount"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <input
                        type="hidden"
                        name="organization_id"
                        value={organizationId}
                    />
                    <input
                        type="hidden"
                        name="academic_year_id"
                        value={yearId}
                    />
                    <input
                        type="hidden"
                        name="enrollment_id"
                        value={student?.enrollment_id ?? ''}
                    />

                    {student ? (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-card p-3 text-sm">
                            <span className="min-w-0 break-words">
                                <span className="font-medium">
                                    {student.name}
                                </span>{' '}
                                <span className="text-muted-foreground">
                                    {[
                                        student.class,
                                        student.student_number
                                            ? `NIS ${student.student_number}`
                                            : null,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setStudent(null)}
                            >
                                Ganti siswa
                            </Button>
                        </div>
                    ) : (
                        <StudentSearch
                            organizationId={organizationId}
                            onSelect={setStudent}
                        />
                    )}
                    <InputError message={errors.enrollment_id} />

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="disc-fee-type">Jenis biaya</Label>
                            <select
                                id="disc-fee-type"
                                name="fee_type_id"
                                className={selectClass}
                                value={feeTypeId}
                                onChange={(event) =>
                                    setFeeTypeId(event.target.value)
                                }
                                required
                            >
                                {feeTypes.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.fee_type_id} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="disc-value">
                                Besar potongan{' '}
                                {kind === 'PERSEN' ? '(%)' : '(Rp per tagihan)'}
                            </Label>
                            <div className="grid grid-cols-[auto_minmax(0,1fr)] gap-2">
                                <select
                                    name="kind"
                                    aria-label="Jenis potongan"
                                    className={selectClass + ' w-auto'}
                                    value={kind}
                                    onChange={(event) =>
                                        setKind(
                                            event.target.value as
                                                | 'PERSEN'
                                                | 'NOMINAL',
                                        )
                                    }
                                >
                                    <option value="PERSEN">Persen</option>
                                    <option value="NOMINAL">Nominal</option>
                                </select>
                                <Input
                                    id="disc-value"
                                    name="value"
                                    inputMode="numeric"
                                    placeholder={
                                        kind === 'PERSEN'
                                            ? 'mis. 50'
                                            : 'mis. 50.000'
                                    }
                                    maxLength={20}
                                    value={value}
                                    onChange={(event) =>
                                        setValue(event.target.value)
                                    }
                                    required
                                />
                            </div>
                            <InputError message={errors.value ?? errors.kind} />
                        </div>
                    </div>

                    {monthly && months.length > 0 && (
                        <div className="grid gap-1.5 sm:max-w-xs">
                            <Label htmlFor="disc-starts">Mulai berlaku</Label>
                            <select
                                id="disc-starts"
                                name="starts_month"
                                className={selectClass}
                                value={startsMonth}
                                onChange={(event) =>
                                    setStartsMonth(event.target.value)
                                }
                            >
                                {months.map((month, index) => (
                                    <option
                                        key={month.value}
                                        value={month.value}
                                    >
                                        {month.label}
                                        {index === 0 ? ' (seluruh tahun)' : ''}
                                    </option>
                                ))}
                            </select>
                            <p className="text-xs text-muted-foreground">
                                Tagihan bulan sebelumnya tetap bertarif penuh.
                            </p>
                            <InputError message={errors.starts_month} />
                        </div>
                    )}

                    <div className="grid gap-1.5">
                        <Label htmlFor="disc-reason">Alasan</Label>
                        <Input
                            id="disc-reason"
                            name="reason"
                            maxLength={reasonMax}
                            placeholder="mis. Yatim, anak guru, beasiswa prestasi"
                            required
                        />
                        <InputError message={errors.reason} />
                    </div>

                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            name="apply"
                            value="1"
                            checked={apply}
                            onChange={(event) => setApply(event.target.checked)}
                            className="mt-0.5 size-4 shrink-0 accent-primary"
                        />
                        <span>
                            Terapkan juga ke tagihan yang sudah dibuat
                            {monthly ? ' (sejak bulan mulai berlaku)' : ''}
                        </span>
                    </label>
                    {apply && (
                        <ApplyPreview
                            params={previewParams}
                            waiting="Pilih siswa dan isi besar potongan untuk melihat tagihan yang akan berubah."
                        />
                    )}

                    <InputError
                        message={
                            errors.form ??
                            errors.academic_year_id ??
                            errors.organization_id
                        }
                    />

                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button
                            type="submit"
                            disabled={processing || student === null}
                        >
                            {processing ? 'Menyimpan…' : 'Simpan potongan'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onDone}
                        >
                            Batal
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

function RemoveDiscount({ discount }: { discount: DiscountRow }) {
    const [open, setOpen] = useState(false);
    const [apply, setApply] = useState(false);

    return (
        <>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                className="text-destructive"
                onClick={() => setOpen(true)}
            >
                <Trash2 />
                Hapus
            </Button>
            <FormDialog
                open={open}
                onOpenChange={(next) => {
                    setOpen(next);
                    setApply(false);
                }}
                title={`Hapus potongan ${discount.fee_type} untuk ${discount.name}?`}
                description="Tagihan yang dibuat sesudah ini bertarif penuh."
            >
                <Form
                    action={`/keuangan/potongan/${discount.id}`}
                    method="delete"
                    errorBag={`remove-${discount.id}`}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <label className="flex items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    name="apply"
                                    value="1"
                                    checked={apply}
                                    onChange={(event) =>
                                        setApply(event.target.checked)
                                    }
                                    className="mt-0.5 size-4 shrink-0 accent-primary"
                                />
                                <span>
                                    Kembalikan juga tagihan yang sudah dibuat ke
                                    tarif penuh
                                    {discount.starts_month
                                        ? ` (sejak ${formatMonth(discount.starts_month)})`
                                        : ''}
                                </span>
                            </label>
                            {apply && (
                                <ApplyPreview
                                    params={{ discount_id: discount.id }}
                                    waiting=""
                                />
                            )}
                            <InputError message={errors.form} />
                            <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {processing ? 'Menghapus…' : 'Ya, hapus'}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpen(false)}
                                >
                                    Batal
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>
        </>
    );
}

/**
 * Pratinjau tagihan yang akan berubah bila potongan diterapkan ke tagihan yang sudah dibuat (FN-7a). Hanya baca;
 * angka akhirnya tetap dihitung ulang server saat menyimpan.
 */
function ApplyPreview({
    params,
    waiting,
}: {
    params: Record<string, string> | null;
    waiting: string;
}) {
    const query = params === null ? '' : new URLSearchParams(params).toString();
    const [state, setState] = useState<{
        query: string;
        plan: ApplyPlan | null;
        error: string | null;
    }>({ query: '', plan: null, error: null });

    useEffect(() => {
        if (query === '') {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`/keuangan/potongan/pratinjau?${query}`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then(async (response) => {
                    const body = (await response.json().catch(() => ({}))) as {
                        plan?: ApplyPlan;
                        message?: string;
                    };

                    if (!response.ok || body.plan === undefined) {
                        throw new Error(
                            body.message ?? 'Pratinjau tidak bisa dimuat.',
                        );
                    }

                    setState({ query, plan: body.plan, error: null });
                })
                .catch((error: unknown) => {
                    if (controller.signal.aborted) {
                        return;
                    }

                    setState({
                        query,
                        plan: null,
                        error:
                            error instanceof Error
                                ? error.message
                                : 'Pratinjau tidak bisa dimuat.',
                    });
                });
        }, 400);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [query]);

    if (query === '') {
        return waiting ? (
            <p className="text-xs text-muted-foreground">{waiting}</p>
        ) : null;
    }

    if (state.query !== query) {
        return (
            <p className="text-xs text-muted-foreground">
                Memeriksa tagihan yang sudah dibuat…
            </p>
        );
    }

    if (state.error !== null || state.plan === null) {
        return <InputError message={state.error ?? undefined} />;
    }

    const { changes, skipped, difference } = state.plan;

    return (
        <div className="space-y-2 rounded-lg border bg-muted/30 p-3 text-sm">
            {changes.length === 0 ? (
                <p>Tidak ada tagihan yang sudah dibuat yang perlu diubah.</p>
            ) : (
                <>
                    <p>
                        {changes.length} tagihan akan disesuaikan (
                        {difference <= 0 ? 'berkurang' : 'bertambah'}{' '}
                        {formatRupiah(Math.abs(difference))}):
                    </p>
                    <ul className="max-h-40 space-y-0.5 overflow-y-auto text-xs text-muted-foreground">
                        {changes.map((change) => (
                            <li key={change.id}>
                                {change.description}:{' '}
                                {formatRupiah(change.old_amount)} →{' '}
                                {formatRupiah(change.new_amount)}
                                {change.status === 'LUNAS' && ' (lunas)'}
                            </li>
                        ))}
                    </ul>
                </>
            )}
            {skipped.length > 0 && (
                <div className="text-xs text-amber-700 dark:text-amber-300">
                    <p>{skipped.length} tagihan dilewati:</p>
                    <ul className="max-h-32 space-y-0.5 overflow-y-auto">
                        {skipped.map((item, index) => (
                            <li key={`${item.description}-${index}`}>
                                {item.description} — {item.reason}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}

function Empty({ children }: { children: React.ReactNode }) {
    return (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}
