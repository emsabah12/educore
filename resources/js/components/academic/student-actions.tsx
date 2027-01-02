import { Form } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useState } from 'react';
import { NikField } from '@/components/nik-field';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/native-select';

/*
 * Form aksi di detail siswa (AC-1c-b1, PRD-002 §6). Semua aturan & hak akses tetap dicek server;
 * form di sini hanya membantu (batas tanggal, pilihan yang tersedia).
 */

export type Option = { value: string; label: string };

export type GuardianAccount = {
    status: 'NONE' | 'ACTIVE' | 'INACTIVE';
    login: string | null;
    must_change: boolean;
    /** Boleh diatur dari halaman siswa (murni orang tua/wali). */
    manageable: boolean;
    /** Alasan bila tidak boleh diatur di sini. */
    reason: string | null;
};

export type ProfileValues = {
    name: string;
    gender: string | null;
    birth_place: string | null;
    birth_date: string | null;
    phone: string | null;
    address: string | null;
    nisn: string | null;
    /** NIK lengkap (hanya untuk form ubah). */
    nik: string | null;
};

export type StudentManageData = {
    today: string;
    profile: ProfileValues | null;
    /** Data pelengkap (AC-16a-1); kunci = nama isian, kosong = belum diisi. */
    supplement: Record<string, string> | null;
    /** Pilihan kebutuhan khusus; null = tidak boleh mengubah kesehatan. */
    specialNeeds: Option[] | null;
    guardians: boolean;
    /** Akun login orang tua/wali (AC-7a): id tautan → status akun. */
    guardianAccounts: Record<string, GuardianAccount>;
    maxGuardians: number;
    enrollTargets: Option[];
    options: {
        genders: Option[];
        entryTypes: Option[];
        endReasons: Option[];
        relations: Option[];
        religions: Option[];
        residences: Option[];
        uniformSizes: Option[];
    };
};

export type EnrollmentRef = {
    id: string;
    organization: string;
    student_number: string | null;
    entry_type_code: string;
    start_date: string;
    end_date: string | null;
    previous_school: string | null;
    previous_school_npsn: string | null;
    previous_school_address: string | null;
    previous_certificate_number: string | null;
};

export const textareaClass =
    'min-h-20 w-full rounded-md border border-input bg-transparent px-3.5 py-2.5 text-base outline-none transition-colors placeholder:text-muted-foreground hover:border-foreground/60 focus-visible:border-primary focus-visible:ring-1 focus-visible:ring-primary disabled:cursor-not-allowed disabled:bg-muted disabled:opacity-60 md:text-sm';

/** Nama isian untuk ringkasan kesalahan. */
const fieldLabels: Record<string, string> = {
    name: 'Nama lengkap',
    gender: 'Jenis kelamin',
    birth_place: 'Tempat lahir',
    birth_date: 'Tanggal lahir',
    phone: 'Nomor HP',
    address: 'Alamat',
    nisn: 'NISN',
    nik: 'NIK',
    organization_id: 'Lembaga',
    student_number: 'Nomor induk',
    start_date: 'Tanggal masuk',
    entry_type: 'Jenis masuk',
    end_date: 'Tanggal keluar',
    end_reason: 'Alasan',
    end_note: 'Keterangan',
    reason: 'Alasan',
    relation: 'Hubungan',
    membership_id: 'Orang yang dipilih',
    new_primary_id: 'Kontak utama pengganti',
    code: 'Kode',
    grade_min: 'Tingkat dari',
    grade_max: 'Tingkat sampai',
    subject_ids: 'Mata pelajaran',
    teacher_employee_id: 'Guru pengampu',
    source_class_id: 'Kelas sumber',
    class_subject_id: 'Mata pelajaran',
    day_of_week: 'Hari',
    start_time: 'Jam mulai',
    end_time: 'Jam selesai',
    religion: 'Agama',
    address_rt: 'RT',
    address_rw: 'RW',
    village: 'Desa/kelurahan',
    district: 'Kecamatan',
    regency: 'Kabupaten/kota',
    province: 'Provinsi',
    postal_code: 'Kode pos',
    family_card: 'No. KK',
    birth_certificate: 'Nomor akta lahir',
    child_order: 'Anak ke-',
    sibling_count: 'Jumlah saudara kandung',
    residence_type: 'Tempat tinggal',
    aid_card: 'Nomor KIP',
    uniform_size: 'Ukuran seragam',
    previous_school: 'Sekolah asal',
    life_status: 'Keadaan',
    last_education: 'Pendidikan terakhir',
    occupation: 'Pekerjaan',
    income_range: 'Penghasilan',
    students: 'Siswa yang ditautkan',
    contact_email: 'Email',
    relation_note: 'Keterangan hubungan',
    previous_school_address: 'Alamat sekolah asal',
    blood_type: 'Golongan darah',
    allergies: 'Alergi',
    medical_history: 'Riwayat penyakit',
    special_needs: 'Kebutuhan khusus',
    student_id: 'Siswa',
    make_primary: 'Kontak utama',
    previous_school_npsn: 'NPSN sekolah asal',
    previous_certificate_number: 'Nomor ijazah',
    form: 'Formulir',
};

// ── Ubah data diri ───────────────────────────────────────────────────────────

export function ProfileForm({
    studentId,
    manage,
    values,
    onDone,
}: {
    studentId: string;
    manage: StudentManageData;
    values: ProfileValues;
    onDone: () => void;
}) {
    // Untuk peringatan NIK vs tanggal lahir/jenis kelamin (tidak menghalangi simpan).
    const [birthDate, setBirthDate] = useState(values.birth_date ?? '');
    const [gender, setGender] = useState(values.gender ?? '');

    return (
        <ActionForm
            title="Ubah data diri"
            action={`/siswa/${studentId}`}
            method="patch"
            errorBag="studentProfile"
            submitLabel="Simpan data diri"
            onDone={onDone}
            note="Kolom yang dikosongkan berarti datanya dihapus (kecuali NIK yang sudah tercatat). Data diri melekat pada orangnya, jadi perubahan nama ikut terlihat di semua lembaga (dan di data pegawai/akun login bila orang ini juga punya)."
        >
            {(errors) => (
                <>
                    <Field
                        id="sp-name"
                        label="Nama lengkap"
                        required
                        error={errors.name}
                    >
                        <Input
                            id="sp-name"
                            name="name"
                            defaultValue={values.name}
                            maxLength={200}
                            required
                        />
                    </Field>
                    <Field
                        id="sp-gender"
                        label="Jenis kelamin"
                        required
                        error={errors.gender}
                    >
                        <SelectOptions
                            id="sp-gender"
                            name="gender"
                            options={manage.options.genders}
                            placeholder="Pilih"
                            defaultValue={values.gender ?? ''}
                            onChange={setGender}
                            required
                        />
                    </Field>
                    <Field
                        id="sp-birth-place"
                        label="Tempat lahir"
                        error={errors.birth_place}
                    >
                        <Input
                            id="sp-birth-place"
                            name="birth_place"
                            defaultValue={values.birth_place ?? ''}
                            maxLength={100}
                        />
                    </Field>
                    <Field
                        id="sp-birth-date"
                        label="Tanggal lahir"
                        error={errors.birth_date}
                    >
                        <Input
                            id="sp-birth-date"
                            name="birth_date"
                            type="date"
                            max={manage.today}
                            defaultValue={values.birth_date ?? ''}
                            onChange={(event) =>
                                setBirthDate(event.target.value)
                            }
                        />
                    </Field>
                    <Field id="sp-nisn" label="NISN" error={errors.nisn}>
                        <Input
                            id="sp-nisn"
                            name="nisn"
                            inputMode="numeric"
                            defaultValue={values.nisn ?? ''}
                            maxLength={12}
                        />
                    </Field>
                    <NikField
                        id="sp-nik"
                        required={Boolean(values.nik)}
                        defaultValue={values.nik ?? ''}
                        birthDate={birthDate}
                        gender={gender}
                        error={errors.nik}
                        hint={values.nik ? undefined : 'Opsional.'}
                    />
                    <Field id="sp-phone" label="Nomor HP" error={errors.phone}>
                        <Input
                            id="sp-phone"
                            name="phone"
                            type="tel"
                            inputMode="tel"
                            defaultValue={values.phone ?? ''}
                            maxLength={25}
                        />
                    </Field>
                    <Field
                        id="sp-address"
                        label="Alamat (jalan/dusun)"
                        error={errors.address}
                        className="sm:col-span-2"
                    >
                        <textarea
                            id="sp-address"
                            name="address"
                            defaultValue={values.address ?? ''}
                            maxLength={500}
                            rows={2}
                            className={textareaClass}
                        />
                    </Field>
                </>
            )}
        </ActionForm>
    );
}

// ── Daftarkan ke lembaga lain ────────────────────────────────────────────────

export function EnrollForm({
    studentId,
    manage,
    onDone,
}: {
    studentId: string;
    manage: StudentManageData;
    onDone: () => void;
}) {
    return (
        <ActionForm
            title="Daftarkan ke lembaga lain"
            action={`/siswa/${studentId}/pendaftaran`}
            errorBag="enroll"
            submitLabel="Daftarkan"
            onDone={onDone}
            note="Pilihan lembaga hanya lembaga yang boleh Anda kelola dan belum mencatat siswa ini sebagai siswa aktif. Pendaftaran di lembaga lain tidak berubah."
        >
            {(errors) => (
                <>
                    <Field
                        id="en-org"
                        label="Lembaga"
                        required
                        error={errors.organization_id}
                    >
                        <SelectOptions
                            id="en-org"
                            name="organization_id"
                            options={manage.enrollTargets}
                            placeholder="Pilih lembaga"
                            defaultValue={
                                manage.enrollTargets.length === 1
                                    ? manage.enrollTargets[0].value
                                    : ''
                            }
                            required
                        />
                    </Field>
                    <EnrollmentFields
                        prefix="en"
                        manage={manage}
                        errors={errors}
                        maxStart={manage.today}
                    />
                </>
            )}
        </ActionForm>
    );
}

// ── Ubah pendaftaran ─────────────────────────────────────────────────────────

export function EditEnrollmentForm({
    studentId,
    enrollment,
    manage,
    onDone,
}: {
    studentId: string;
    enrollment: EnrollmentRef;
    manage: StudentManageData;
    onDone: () => void;
}) {
    return (
        <ActionForm
            title={`Ubah pendaftaran di ${enrollment.organization}`}
            action={`/siswa/${studentId}/pendaftaran/${enrollment.id}`}
            method="patch"
            errorBag="enrollment"
            submitLabel="Simpan pendaftaran"
            onDone={onDone}
            note="Untuk memperbaiki salah input. Nomor induk yang dikosongkan berarti dihapus."
        >
            {(errors) => (
                <>
                    <EnrollmentFields
                        prefix="ee"
                        manage={manage}
                        errors={errors}
                        maxStart={enrollment.end_date ?? manage.today}
                        values={enrollment}
                    />
                    <Field
                        id="ee-school"
                        label="Sekolah asal"
                        error={errors.previous_school}
                    >
                        <Input
                            id="ee-school"
                            name="previous_school"
                            defaultValue={enrollment.previous_school ?? ''}
                            maxLength={150}
                            placeholder="Sekolah sebelum masuk lembaga ini"
                        />
                    </Field>
                    <Field
                        id="ee-npsn"
                        label="NPSN sekolah asal"
                        error={errors.previous_school_npsn}
                    >
                        <Input
                            id="ee-npsn"
                            name="previous_school_npsn"
                            inputMode="numeric"
                            defaultValue={enrollment.previous_school_npsn ?? ''}
                            maxLength={10}
                            placeholder="8 angka"
                        />
                    </Field>
                    <Field
                        id="ee-address"
                        label="Alamat sekolah asal"
                        error={errors.previous_school_address}
                    >
                        <Input
                            id="ee-address"
                            name="previous_school_address"
                            defaultValue={
                                enrollment.previous_school_address ?? ''
                            }
                            maxLength={300}
                        />
                    </Field>
                    <Field
                        id="ee-certificate"
                        label="Nomor ijazah sekolah asal"
                        error={errors.previous_certificate_number}
                    >
                        <Input
                            id="ee-certificate"
                            name="previous_certificate_number"
                            defaultValue={
                                enrollment.previous_certificate_number ?? ''
                            }
                            maxLength={50}
                        />
                    </Field>
                </>
            )}
        </ActionForm>
    );
}

// ── Tutup pendaftaran ────────────────────────────────────────────────────────

export function CloseEnrollmentForm({
    studentId,
    enrollment,
    manage,
    onDone,
}: {
    studentId: string;
    enrollment: EnrollmentRef;
    manage: StudentManageData;
    onDone: () => void;
}) {
    return (
        <ActionForm
            title={`Tutup pendaftaran di ${enrollment.organization}`}
            action={`/siswa/${studentId}/pendaftaran/${enrollment.id}/tutup`}
            errorBag="closeEnrollment"
            submitLabel="Tutup pendaftaran"
            destructive
            onDone={onDone}
            note="Siswa tidak lagi aktif di lembaga ini dan ikut keluar dari kelasnya di lembaga ini. Data siswa, riwayat, dan pendaftaran di lembaga lain tetap ada."
        >
            {(errors) => (
                <>
                    <Field
                        id="ce-date"
                        label="Tanggal keluar"
                        required
                        error={errors.end_date}
                    >
                        <Input
                            id="ce-date"
                            name="end_date"
                            type="date"
                            min={enrollment.start_date}
                            max={manage.today}
                            defaultValue={manage.today}
                            required
                        />
                    </Field>
                    <Field
                        id="ce-reason"
                        label="Alasan"
                        required
                        error={errors.end_reason}
                    >
                        <SelectOptions
                            id="ce-reason"
                            name="end_reason"
                            options={manage.options.endReasons}
                            placeholder="Pilih alasan"
                            required
                        />
                    </Field>
                    <Field
                        id="ce-note"
                        label="Keterangan (wajib bila alasan Lainnya)"
                        error={errors.end_note}
                        className="sm:col-span-2"
                    >
                        <textarea
                            id="ce-note"
                            name="end_note"
                            maxLength={500}
                            rows={2}
                            className={textareaClass}
                            placeholder="Mis. pindah ke SMP Negeri 1 Bandung"
                        />
                    </Field>
                </>
            )}
        </ActionForm>
    );
}

// ── Bagian bersama ───────────────────────────────────────────────────────────

function EnrollmentFields({
    prefix,
    manage,
    errors,
    maxStart,
    values,
}: {
    prefix: string;
    manage: StudentManageData;
    errors: Record<string, string | undefined>;
    maxStart: string;
    values?: EnrollmentRef;
}) {
    return (
        <>
            <Field
                id={`${prefix}-number`}
                label="Nomor induk di lembaga ini"
                error={errors.student_number}
            >
                <Input
                    id={`${prefix}-number`}
                    name="student_number"
                    defaultValue={values?.student_number ?? ''}
                    maxLength={30}
                    className="uppercase"
                />
            </Field>
            <Field
                id={`${prefix}-start`}
                label="Tanggal masuk"
                required
                error={errors.start_date}
            >
                <Input
                    id={`${prefix}-start`}
                    name="start_date"
                    type="date"
                    max={maxStart}
                    defaultValue={values?.start_date ?? manage.today}
                    required
                />
            </Field>
            <Field
                id={`${prefix}-entry`}
                label="Jenis masuk"
                required
                error={errors.entry_type}
            >
                <SelectOptions
                    id={`${prefix}-entry`}
                    name="entry_type"
                    options={manage.options.entryTypes}
                    placeholder="Pilih"
                    defaultValue={values?.entry_type_code ?? 'BARU'}
                    required
                />
            </Field>
        </>
    );
}

export function ActionForm({
    title,
    action,
    method = 'post',
    errorBag,
    submitLabel,
    destructive = false,
    note,
    onDone,
    children,
}: {
    title: string;
    action: string;
    method?: 'post' | 'patch' | 'delete';
    errorBag: string;
    submitLabel: string;
    destructive?: boolean;
    note?: string;
    onDone: () => void;
    children: (errors: Record<string, string | undefined>) => React.ReactNode;
}) {
    // UX-3: form aksi akademik selalu tampil di pop-up; induk hanya memasangnya saat aksi dipilih.
    return (
        <FormDialog
            open
            onOpenChange={(open) => {
                if (!open) {
                    onDone();
                }
            }}
            title={title}
            description={note}
            wide
        >
            <Form
                action={action}
                method={method}
                errorBag={errorBag}
                options={{ preserveScroll: true }}
                onSuccess={onDone}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <InputError message={errors.form} />

                        <div className="grid gap-4 sm:grid-cols-2">
                            {children(errors)}
                        </div>

                        <ErrorSummary errors={errors} />

                        <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                            <Button
                                type="submit"
                                variant={
                                    destructive ? 'destructive' : 'default'
                                }
                                disabled={processing}
                            >
                                {processing ? 'Menyimpan…' : submitLabel}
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
        </FormDialog>
    );
}

/** Ringkasan di atas tombol simpan agar pengguna tidak menebak isian mana yang salah. */
function ErrorSummary({
    errors,
}: {
    errors: Record<string, string | undefined>;
}) {
    const fields = Object.entries(errors)
        .filter((entry) => typeof entry[1] === 'string')
        .map(([field]) => fieldLabels[field] ?? field);

    if (fields.length === 0) {
        return null;
    }

    return (
        <p
            role="alert"
            className="flex gap-2 rounded-md border border-red-500/50 bg-red-50 p-3 text-sm text-red-900 dark:bg-red-950/40 dark:text-red-100"
        >
            <CircleAlert className="mt-0.5 size-4 shrink-0" />
            <span>
                {fields.length === 1
                    ? 'Ada 1 isian yang perlu diperbaiki: '
                    : `Ada ${fields.length} isian yang perlu diperbaiki: `}
                {fields.join(', ')}.
            </span>
        </p>
    );
}

export function Field({
    id,
    label,
    required = false,
    error,
    className = '',
    children,
}: {
    id: string;
    label: string;
    required?: boolean;
    error?: string;
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <div className={'grid content-start gap-1.5 ' + className}>
            <Label htmlFor={id}>
                {label}
                {required && (
                    <span className="text-red-600 dark:text-red-400"> *</span>
                )}
            </Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

export function SelectOptions({
    id,
    name,
    options,
    placeholder,
    defaultValue = '',
    required = false,
    onChange,
}: {
    id: string;
    name: string;
    options: Option[];
    placeholder: string;
    defaultValue?: string;
    required?: boolean;
    onChange?: (value: string) => void;
}) {
    return (
        <select
            id={id}
            name={name}
            className={selectClass}
            defaultValue={defaultValue}
            required={required}
            onChange={(event) => onChange?.(event.target.value)}
        >
            <option value="" disabled={required}>
                {placeholder}
            </option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
}

// ── Buka kembali pendaftaran (§18 P2) ────────────────────────────────────────

/** Admin Yayasan saja; alasan wajib. Kelas yang tertutup bersamaan dibuka lagi bila masih bisa. */
export function ReopenEnrollmentForm({
    studentId,
    enrollment,
    onDone,
}: {
    studentId: string;
    enrollment: { id: string; organization: string };
    onDone: () => void;
}) {
    return (
        <ActionForm
            title={`Buka kembali pendaftaran di ${enrollment.organization}`}
            action={`/siswa/${studentId}/pendaftaran/${enrollment.id}/buka-kembali`}
            errorBag="reopenEnrollment"
            submitLabel="Buka kembali"
            onDone={onDone}
            note="Untuk pendaftaran yang salah ditutup. Tanggal & alasan keluar dihapus; kelas yang ikut tertutup pada tanggal itu dibuka lagi bila kelasnya masih bisa diisi."
        >
            {(errors) => (
                <Field
                    id={`reopen-${enrollment.id}`}
                    label="Alasan"
                    required
                    error={errors.reason}
                    className="sm:col-span-2"
                >
                    <textarea
                        id={`reopen-${enrollment.id}`}
                        name="reason"
                        maxLength={500}
                        required
                        className={textareaClass}
                        placeholder="Mis. salah memilih siswa saat menutup pendaftaran"
                    />
                </Field>
            )}
        </ActionForm>
    );
}

export { selectClass };
