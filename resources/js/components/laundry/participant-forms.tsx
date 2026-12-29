import { Form } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import type { StudentHit } from '@/components/finance/student-search';
import { StudentSearch } from '@/components/finance/student-search';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type PartnerOption = { id: string; name: string };

export type ParticipantRef = {
    id: string;
    name: string;
    partner_id: string;
    partner: string;
    start_on: string;
};

function Field({
    id,
    label,
    error,
    hint,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function PartnerSelect({
    id,
    partners,
}: {
    id: string;
    partners: PartnerOption[];
}) {
    return (
        <select
            id={id}
            name="partner_id"
            className={selectClass}
            defaultValue={partners.length === 1 ? partners[0].id : ''}
            required
        >
            <option value="" disabled>
                Pilih mitra
            </option>
            {partners.map((partner) => (
                <option key={partner.id} value={partner.id}>
                    {partner.name}
                </option>
            ))}
        </select>
    );
}

/** Tambah peserta (PRD-014 §5 butir 1–2). */
export function AddParticipantForm({
    organizationId,
    partners,
    today,
    onDone,
}: {
    organizationId: string;
    partners: PartnerOption[];
    today: string;
    onDone: () => void;
}) {
    const [student, setStudent] = useState<StudentHit | null>(null);

    return (
        <Form
            action="/laundry/peserta"
            method="post"
            errorBag="create"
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
                        name="enrollment_id"
                        value={student?.enrollment_id ?? ''}
                    />
                    {student ? (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3">
                            <div className="min-w-0 text-sm">
                                <p className="font-medium break-words">
                                    {student.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {student.student_number
                                        ? `NIS ${student.student_number}`
                                        : 'Tanpa NIS'}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setStudent(null)}
                            >
                                Ganti santri
                            </Button>
                        </div>
                    ) : (
                        <StudentSearch
                            url="/laundry/peserta/cari-santri"
                            organizationId={organizationId}
                            onSelect={setStudent}
                        />
                    )}
                    <InputError message={errors.enrollment_id} />
                    <Field
                        id="add-partner"
                        label="Mitra"
                        error={errors.partner_id}
                    >
                        <PartnerSelect id="add-partner" partners={partners} />
                    </Field>
                    <Field
                        id="add-start"
                        label="Tanggal mulai"
                        error={errors.start_on}
                    >
                        <Input
                            id="add-start"
                            name="start_on"
                            type="date"
                            defaultValue={today}
                            required
                        />
                    </Field>
                    <InputError message={errors.form} />
                    <Button type="submit" disabled={processing || !student}>
                        Tambah peserta
                    </Button>
                </>
            )}
        </Form>
    );
}

/** Ganti mitra (PRD-014 §5 butir 3). */
export function SwitchPartnerForm({
    participant,
    partners,
    today,
    onDone,
}: {
    participant: ParticipantRef;
    partners: PartnerOption[];
    today: string;
    onDone: () => void;
}) {
    const others = partners.filter(
        (partner) => partner.id !== participant.partner_id,
    );

    if (others.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Belum ada mitra laundry lain yang aktif di lembaga ini.
                Tambahkan dulu lewat menu Mitra.
            </p>
        );
    }

    return (
        <Form
            action={`/laundry/peserta/${participant.id}/ganti-mitra`}
            method="post"
            errorBag="switch"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <p className="text-sm">
                        Mitra sekarang: <strong>{participant.partner}</strong>
                    </p>
                    <Field
                        id="switch-partner"
                        label="Mitra baru"
                        error={errors.partner_id}
                    >
                        <PartnerSelect id="switch-partner" partners={others} />
                    </Field>
                    <Field
                        id="switch-date"
                        label="Berlaku mulai"
                        error={errors.effective_on}
                        hint="Mitra lama selesai sehari sebelum tanggal ini."
                    >
                        <Input
                            id="switch-date"
                            name="effective_on"
                            type="date"
                            min={participant.start_on}
                            defaultValue={
                                participant.start_on > today
                                    ? participant.start_on
                                    : today
                            }
                            required
                        />
                    </Field>
                    <InputError message={errors.form} />
                    <Button type="submit" disabled={processing}>
                        Ganti mitra
                    </Button>
                </>
            )}
        </Form>
    );
}

/** Berhenti, atau batalkan bila belum berjalan (PRD-014 §5 butir 4). */
export function EndParticipantForm({
    participant,
    mode,
    today,
    onDone,
}: {
    participant: ParticipantRef;
    mode: 'stop' | 'cancel';
    today: string;
    onDone: () => void;
}) {
    return (
        <Form
            action={`/laundry/peserta/${participant.id}/${mode === 'stop' ? 'berhenti' : 'batalkan'}`}
            method="post"
            errorBag={mode}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    {mode === 'stop' && (
                        <Field
                            id="stop-date"
                            label="Hari terakhir menjadi peserta"
                            error={errors.last_on}
                        >
                            <Input
                                id="stop-date"
                                name="last_on"
                                type="date"
                                min={participant.start_on}
                                defaultValue={
                                    participant.start_on > today
                                        ? participant.start_on
                                        : today
                                }
                                required
                            />
                        </Field>
                    )}
                    <Field
                        id="end-reason"
                        label="Alasan"
                        error={errors.reason}
                        hint="5–200 karakter. Tidak terlihat oleh mitra."
                    >
                        <Input
                            id="end-reason"
                            name="reason"
                            maxLength={200}
                            required
                        />
                    </Field>
                    <InputError message={errors.form} />
                    <Button
                        type="submit"
                        variant="destructive"
                        disabled={processing}
                    >
                        {mode === 'stop'
                            ? 'Simpan berhenti'
                            : 'Batalkan kepesertaan'}
                    </Button>
                </>
            )}
        </Form>
    );
}
