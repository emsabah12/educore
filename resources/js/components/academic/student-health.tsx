import {
    ActionForm,
    Field,
    SelectOptions,
    textareaClass,
    type Option,
} from '@/components/academic/student-actions';
import InputError from '@/components/input-error';

/** Kesehatan santri (PRD-002 §29.2, AC-16a-3). Hanya dikirim bagi pemilik izin lihat kesehatan. */
export type StudentHealth = {
    blood_type: string | null;
    allergies: string | null;
    medical_history: string | null;
    /** Kode F-PD. */
    special_needs: string[];
    /** Nama kebutuhan khusus. */
    needs: string[];
};

const BLOOD_TYPES: Option[] = ['A', 'B', 'AB', 'O'].map((value) => ({
    value,
    label: value,
}));

export function HealthForm({
    studentId,
    health,
    specialNeeds,
    onDone,
}: {
    studentId: string;
    health: StudentHealth;
    specialNeeds: Option[];
    onDone: () => void;
}) {
    return (
        <ActionForm
            title="Ubah kesehatan"
            action={`/siswa/${studentId}/kesehatan`}
            method="patch"
            errorBag="studentHealth"
            submitLabel="Simpan kesehatan"
            onDone={onDone}
            note="Alergi dan riwayat penyakit juga terlihat oleh pengurus asrama dan wali kamarnya selama ia tinggal di asrama."
        >
            {(errors) => (
                <>
                    <Field
                        id="sh-blood"
                        label="Golongan darah"
                        error={errors.blood_type}
                    >
                        <SelectOptions
                            id="sh-blood"
                            name="blood_type"
                            options={BLOOD_TYPES}
                            placeholder="Belum diisi"
                            defaultValue={health.blood_type ?? ''}
                        />
                    </Field>
                    <div className="space-y-4 sm:col-span-2">
                        <Field
                            id="sh-allergies"
                            label="Alergi"
                            error={errors.allergies}
                        >
                            <textarea
                                id="sh-allergies"
                                name="allergies"
                                className={textareaClass}
                                defaultValue={health.allergies ?? ''}
                                maxLength={300}
                                placeholder="mis. Udang, antibiotik penisilin"
                            />
                        </Field>
                        <Field
                            id="sh-history"
                            label="Riwayat penyakit"
                            error={errors.medical_history}
                        >
                            <textarea
                                id="sh-history"
                                name="medical_history"
                                className={textareaClass}
                                defaultValue={health.medical_history ?? ''}
                                maxLength={500}
                                placeholder="mis. Asma, membawa inhaler"
                            />
                        </Field>
                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">
                                Kebutuhan khusus
                            </legend>
                            <p className="text-xs text-muted-foreground">
                                Boleh lebih dari satu. Tidak mencentang apa pun
                                berarti belum diisi.
                            </p>
                            <div className="grid gap-x-4 gap-y-2 sm:grid-cols-2">
                                {specialNeeds.map((need) => (
                                    <label
                                        key={need.value}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <input
                                            type="checkbox"
                                            name="special_needs[]"
                                            value={need.value}
                                            defaultChecked={health.special_needs.includes(
                                                need.value,
                                            )}
                                            className="size-4 rounded border-input accent-foreground"
                                        />
                                        {need.label}
                                    </label>
                                ))}
                            </div>
                            <InputError message={errors.special_needs} />
                        </fieldset>
                    </div>
                </>
            )}
        </ActionForm>
    );
}
