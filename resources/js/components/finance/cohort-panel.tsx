import { Form } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * Angkatan tarif santri di Kasir (PRD-003 §25.3, FN-10a). Tampil hanya bila lembaga ini punya tarif per angkatan.
 * Angkatan otomatis = tahun ajaran paling akhir antara masuk lembaga ini dan masuk sekolah formal saat ini; petugas
 * pengelola tagihan bisa menetapkannya manual (alasan wajib) atau mengembalikannya ke otomatis.
 */

export type CohortInfo = {
    label: string | null;
    manual: boolean;
    reason: string | null;
    canManage: boolean;
    options: { value: string; label: string }[];
    reasonMax: number;
};

const URL = '/keuangan/angkatan-tarif';

export function CohortPanel({
    cohort,
    organizationId,
    enrollmentId,
    studentName,
}: {
    cohort: CohortInfo;
    organizationId: string;
    enrollmentId: string;
    studentName: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <div className="flex flex-wrap items-center gap-2 text-sm">
            <span className="text-muted-foreground">Angkatan tarif</span>
            <span className="font-medium">
                {cohort.label ?? 'tidak bisa dihitung'}
            </span>
            <Badge variant={cohort.manual ? 'secondary' : 'outline'}>
                {cohort.manual ? 'Manual' : 'Otomatis'}
            </Badge>
            {cohort.manual && cohort.reason && (
                <span className="text-xs break-words text-muted-foreground">
                    ({cohort.reason})
                </span>
            )}

            {cohort.canManage && (
                <>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => setOpen(true)}
                    >
                        <CalendarClock />
                        Ubah angkatan
                    </Button>
                    {cohort.manual && (
                        <ConfirmAction
                            trigger={
                                <Button type="button" size="sm" variant="ghost">
                                    Kembalikan ke otomatis
                                </Button>
                            }
                            title="Kembalikan angkatan ke otomatis?"
                            description="Tagihan yang sudah dibuat tidak berubah; tagihan berikutnya memakai angkatan hasil hitungan otomatis."
                            action={URL}
                            method="delete"
                            confirmLabel="Kembalikan"
                            hidden={{
                                organization_id: organizationId,
                                enrollment_id: enrollmentId,
                            }}
                            errorBag="cohort-remove"
                        />
                    )}
                    <FormDialog
                        open={open}
                        onOpenChange={setOpen}
                        title="Ubah angkatan tarif"
                        description={`Angkatan tarif ${studentName} untuk tagihan yang dibuat sesudah ini. Tagihan yang sudah ada tidak berubah.`}
                    >
                        {open && (
                            <CohortForm
                                cohort={cohort}
                                organizationId={organizationId}
                                enrollmentId={enrollmentId}
                                onDone={() => setOpen(false)}
                            />
                        )}
                    </FormDialog>
                </>
            )}
        </div>
    );
}

function CohortForm({
    cohort,
    organizationId,
    enrollmentId,
    onDone,
}: {
    cohort: CohortInfo;
    organizationId: string;
    enrollmentId: string;
    onDone: () => void;
}) {
    const current = cohort.label?.slice(0, 4) ?? cohort.options[1]?.value ?? '';

    return (
        <Form
            action={URL}
            method="post"
            errorBag="cohort-set"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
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
                        name="enrollment_id"
                        value={enrollmentId}
                    />
                    <div className="grid gap-1.5">
                        <Label htmlFor="cohort-value">Angkatan</Label>
                        <select
                            id="cohort-value"
                            name="cohort"
                            className={selectClass}
                            defaultValue={current}
                            required
                        >
                            {cohort.options.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.cohort} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="cohort-reason">Alasan</Label>
                        <Input
                            id="cohort-reason"
                            name="reason"
                            maxLength={cohort.reasonMax}
                            placeholder="mis. Kesepakatan saat masuk"
                            defaultValue={
                                cohort.manual ? (cohort.reason ?? '') : ''
                            }
                            required
                        />
                        <InputError message={errors.reason ?? errors.form} />
                    </div>
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button type="submit" size="sm" disabled={processing}>
                            Simpan
                        </Button>
                        <Button
                            type="button"
                            size="sm"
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
