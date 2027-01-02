import { Search, X } from 'lucide-react';
import { useState } from 'react';
import {
    ActionForm,
    Field,
    SelectOptions,
    type Option,
} from '@/components/academic/student-actions';
import {
    RelationFields,
    acceptsRelationNote,
} from '@/components/academic/guardian-actions';
import { selectClass } from '@/components/native-select';
import InputError from '@/components/input-error';
import { NikField } from '@/components/nik-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * Form Master data → Orang tua/wali (PRD-002 §29.2, AC-16a-2): tambah (wajib memilih siswa), ubah, tautkan ke
 * siswa lain. Semua aturan & hak akses tetap dicek server.
 */

export type GuardianFormData = {
    today: string;
    /** Penghasilan hanya bagi yang berhak. */
    withIncome: boolean;
    options: {
        genders: Option[];
        relations: Option[];
        lifeStatuses: Option[];
        educations: Option[];
        occupations: Option[];
        incomes: Option[];
    };
};

export type GuardianValues = {
    name: string;
    gender: string;
    phone: string;
    contact_email: string;
    birth_place: string;
    birth_date: string;
    life_status: string;
    last_education: string;
    occupation: string;
    income_range: string;
};

type Errors = Record<string, string | undefined>;

const checkboxClass = 'size-4 rounded border-input accent-foreground';

// ── Isian bersama ────────────────────────────────────────────────────────────

function GuardianFields({
    form,
    errors,
    values,
    locked = false,
}: {
    form: GuardianFormData;
    errors: Errors;
    values?: GuardianValues;
    /** Juga pegawai/siswa: data dirinya diubah dari menu masing-masing. */
    locked?: boolean;
}) {
    const [gender, setGender] = useState(values?.gender ?? '');
    const [birthDate, setBirthDate] = useState(values?.birth_date ?? '');
    const select = (
        name: keyof GuardianValues,
        label: string,
        options: Option[],
    ) => (
        <Field id={`gf-${name}`} label={label} error={errors[name]}>
            <SelectOptions
                id={`gf-${name}`}
                name={name}
                options={options}
                placeholder="Belum diisi"
                defaultValue={values?.[name] ?? ''}
            />
        </Field>
    );

    return (
        <>
            {!locked && (
                <>
                    <Field
                        id="gf-name"
                        label="Nama lengkap"
                        required
                        error={errors.name}
                    >
                        <Input
                            id="gf-name"
                            name="name"
                            defaultValue={values?.name}
                            maxLength={200}
                            required
                        />
                    </Field>
                    <Field
                        id="gf-gender"
                        label="Jenis kelamin"
                        error={errors.gender}
                    >
                        <SelectOptions
                            id="gf-gender"
                            name="gender"
                            options={form.options.genders}
                            placeholder="Belum diisi"
                            defaultValue={values?.gender ?? ''}
                            onChange={setGender}
                        />
                    </Field>
                    <Field id="gf-phone" label="Nomor HP" error={errors.phone}>
                        <Input
                            id="gf-phone"
                            name="phone"
                            type="tel"
                            inputMode="tel"
                            defaultValue={values?.phone}
                            maxLength={25}
                        />
                        <p className="text-xs text-muted-foreground">
                            Satu nomor hanya untuk satu orang tua/wali.
                        </p>
                    </Field>
                    <NikField
                        id="gf-nik"
                        required={false}
                        birthDate={birthDate}
                        gender={gender}
                        error={errors.nik}
                        hint={
                            values
                                ? 'Kosongkan bila NIK tidak berubah.'
                                : 'Bila NIK sudah tercatat, orang yang sama dipakai ulang.'
                        }
                    />
                    <Field
                        id="gf-contact_email"
                        label="Email"
                        error={errors.contact_email}
                    >
                        <Input
                            id="gf-contact_email"
                            name="contact_email"
                            type="email"
                            defaultValue={values?.contact_email}
                            maxLength={150}
                        />
                        <p className="text-xs text-muted-foreground">
                            Hanya kontak, bukan untuk login.
                        </p>
                    </Field>
                    <Field
                        id="gf-birth_place"
                        label="Tempat lahir"
                        error={errors.birth_place}
                    >
                        <Input
                            id="gf-birth_place"
                            name="birth_place"
                            defaultValue={values?.birth_place}
                            maxLength={100}
                        />
                    </Field>
                    <Field
                        id="gf-birth_date"
                        label="Tanggal lahir"
                        error={errors.birth_date}
                    >
                        <Input
                            id="gf-birth_date"
                            name="birth_date"
                            type="date"
                            max={form.today}
                            defaultValue={values?.birth_date}
                            onChange={(event) =>
                                setBirthDate(event.target.value)
                            }
                        />
                    </Field>
                </>
            )}
            {select('life_status', 'Keadaan', form.options.lifeStatuses)}
            {select(
                'last_education',
                'Pendidikan terakhir',
                form.options.educations,
            )}
            {select('occupation', 'Pekerjaan', form.options.occupations)}
            {form.withIncome &&
                select(
                    'income_range',
                    'Penghasilan per bulan',
                    form.options.incomes,
                )}
        </>
    );
}

// ── Tambah, ubah, tautkan ────────────────────────────────────────────────────

export function CreateGuardianForm({
    form,
    onDone,
}: {
    form: GuardianFormData;
    onDone: () => void;
}) {
    const [students, setStudents] = useState<StudentHit[]>([]);

    return (
        <ActionForm
            title="Tambah orang tua/wali"
            action="/orang-tua"
            errorBag="createGuardian"
            submitLabel="Simpan orang tua/wali"
            onDone={onDone}
            note="Pilih minimal satu siswa. Kakak-adik bisa dipilih sekaligus, jadi orang tuanya cukup diisi sekali."
        >
            {(errors) => (
                <>
                    <GuardianFields form={form} errors={errors} />
                    <div className="space-y-3 border-t pt-4 sm:col-span-2">
                        <h3 className="text-sm font-semibold">
                            Siswa yang ditautkan
                            <span className="text-red-600 dark:text-red-400">
                                {' '}
                                *
                            </span>
                        </h3>
                        {students.map((student, index) => (
                            <ChosenStudent
                                key={student.id}
                                student={student}
                                index={index}
                                relations={form.options.relations}
                                onRemove={() =>
                                    setStudents((current) =>
                                        current.filter(
                                            (item) => item.id !== student.id,
                                        ),
                                    )
                                }
                            />
                        ))}
                        <StudentSearch
                            id="gf-student"
                            chosen={students.map((student) => student.id)}
                            onSelect={(student) =>
                                setStudents((current) => [...current, student])
                            }
                        />
                        <InputError
                            message={
                                errors.students ??
                                Object.entries(errors).find(([key]) =>
                                    key.startsWith('students.'),
                                )?.[1] ??
                                errors.make_primary
                            }
                        />
                    </div>
                </>
            )}
        </ActionForm>
    );
}

export function EditGuardianDataForm({
    guardianId,
    name,
    values,
    locked,
    form,
    onDone,
}: {
    guardianId: string;
    name: string;
    values: GuardianValues;
    locked: boolean;
    form: GuardianFormData;
    onDone: () => void;
}) {
    return (
        <ActionForm
            title={`Ubah data ${name}`}
            action={`/orang-tua/${guardianId}`}
            method="patch"
            errorBag="saveGuardian"
            submitLabel="Simpan data"
            onDone={onDone}
            note={
                locked
                    ? 'Orang ini juga tercatat sebagai pegawai atau siswa. Nama, HP, NIK, dan tanggal lahirnya diubah dari menu Pegawai/Siswa.'
                    : 'Perubahan berlaku untuk semua anaknya. Kolom yang dikosongkan berarti dihapus, kecuali NIK.'
            }
        >
            {(errors) => (
                <GuardianFields
                    form={form}
                    errors={errors}
                    values={values}
                    locked={locked}
                />
            )}
        </ActionForm>
    );
}

export function AttachStudentForm({
    guardianId,
    form,
    canBePrimary,
    onDone,
}: {
    guardianId: string;
    form: GuardianFormData;
    canBePrimary: boolean;
    onDone: () => void;
}) {
    const [student, setStudent] = useState<StudentHit | null>(null);

    return (
        <ActionForm
            title="Tautkan ke siswa lain"
            action={`/orang-tua/${guardianId}/siswa`}
            errorBag="attachStudent"
            submitLabel="Tautkan"
            onDone={onDone}
            note="Mis. adiknya baru masuk. Data orang tua/wali tidak perlu diisi ulang."
        >
            {(errors) => (
                <>
                    <input
                        type="hidden"
                        name="student_id"
                        value={student?.id ?? ''}
                    />
                    <div className="space-y-3 sm:col-span-2">
                        {student ? (
                            <div className="flex items-center justify-between gap-2 rounded-md border p-3 text-sm">
                                <StudentText student={student} />
                                <RemoveButton
                                    label={student.name}
                                    onClick={() => setStudent(null)}
                                />
                            </div>
                        ) : (
                            <StudentSearch
                                id="ga-student"
                                guardianId={guardianId}
                                chosen={[]}
                                onSelect={setStudent}
                            />
                        )}
                        <InputError message={errors.student_id} />
                    </div>
                    <RelationFields
                        prefix="ga"
                        options={form.options.relations}
                        errors={errors}
                    />
                    {canBePrimary && (
                        <label className="flex items-center gap-2 text-sm sm:col-span-2">
                            <input
                                type="checkbox"
                                name="make_primary"
                                value="1"
                                className={checkboxClass}
                            />
                            Jadikan kontak utama siswa ini
                        </label>
                    )}
                </>
            )}
        </ActionForm>
    );
}

// ── Pemilih siswa ────────────────────────────────────────────────────────────

type StudentHit = {
    id: string;
    name: string;
    /** "VII-A, SMP Unit 3". */
    place: string | null;
    guardians: number;
    /** Sudah mencapai batas orang tua/wali. */
    full: boolean;
    linked: boolean;
};

function ChosenStudent({
    student,
    index,
    relations,
    onRemove,
}: {
    student: StudentHit;
    index: number;
    relations: Option[];
    onRemove: () => void;
}) {
    const [relation, setRelation] = useState('');

    return (
        <div className="space-y-3 rounded-md border p-3 text-sm">
            <input
                type="hidden"
                name={`students[${index}][id]`}
                value={student.id}
            />
            <div className="flex items-center justify-between gap-2">
                <StudentText student={student} />
                <RemoveButton label={student.name} onClick={onRemove} />
            </div>
            <div className="grid items-center gap-3 sm:grid-cols-2">
                <select
                    name={`students[${index}][relation]`}
                    className={selectClass}
                    aria-label={`Hubungan dengan ${student.name}`}
                    value={relation}
                    onChange={(event) => setRelation(event.target.value)}
                    required
                >
                    <option value="" disabled>
                        Pilih hubungan
                    </option>
                    {relations.map((relation) => (
                        <option key={relation.value} value={relation.value}>
                            {relation.label}
                        </option>
                    ))}
                </select>
                <label className="flex items-center gap-2">
                    <input
                        type="checkbox"
                        name={`students[${index}][primary]`}
                        value="1"
                        className={checkboxClass}
                    />
                    Jadikan kontak utama
                </label>
                {acceptsRelationNote(relation) && (
                    <Input
                        name={`students[${index}][relation_note]`}
                        aria-label={`Keterangan hubungan dengan ${student.name}`}
                        placeholder="Keterangan, mis. Paman"
                        maxLength={50}
                    />
                )}
            </div>
        </div>
    );
}

function StudentText({ student }: { student: StudentHit }) {
    return (
        <span className="min-w-0">
            <span className="font-medium break-words">{student.name}</span>
            <span className="block text-xs text-muted-foreground">
                {student.place ?? 'Tidak ada pendaftaran aktif'} ·{' '}
                {student.guardians} orang tua/wali
            </span>
        </span>
    );
}

function RemoveButton({
    label,
    onClick,
}: {
    label: string;
    onClick: () => void;
}) {
    return (
        <Button
            type="button"
            size="icon"
            variant="ghost"
            aria-label={`Batal pilih ${label}`}
            onClick={onClick}
        >
            <X />
        </Button>
    );
}

function StudentSearch({
    id,
    guardianId,
    chosen,
    onSelect,
}: {
    id: string;
    guardianId?: string;
    chosen: string[];
    onSelect: (student: StudentHit) => void;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<StudentHit[] | null>(null);
    const [message, setMessage] = useState<string>();
    const [searching, setSearching] = useState(false);

    const search = async () => {
        setSearching(true);
        setMessage(undefined);
        setResults(null);

        try {
            const params = new URLSearchParams({ q: query });

            if (guardianId) {
                params.set('wali', guardianId);
            }

            const response = await fetch(`/orang-tua/cari-siswa?${params}`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (response.status === 429) {
                setMessage(
                    'Terlalu banyak pencarian. Tunggu sebentar lalu coba lagi.',
                );

                return;
            }

            const data = (await response.json()) as {
                message?: string;
                results?: StudentHit[];
            };

            if (response.ok) {
                setResults(data.results ?? []);
            } else {
                setMessage(data.message ?? 'Pencarian gagal. Coba lagi.');
            }
        } catch {
            setMessage(
                'Tidak bisa terhubung ke server. Periksa koneksi lalu coba lagi.',
            );
        } finally {
            setSearching(false);
        }
    };

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>Cari siswa</Label>
            <div className="grid grid-cols-[1fr_auto] gap-2">
                <Input
                    id={id}
                    value={query}
                    maxLength={100}
                    autoComplete="off"
                    placeholder="Nama, NISN, atau nomor induk"
                    onChange={(event) => setQuery(event.target.value)}
                    onKeyDown={(event) => {
                        // Enter mencari, bukan menyimpan form.
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            void search();
                        }
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={searching || query.trim() === ''}
                    onClick={() => void search()}
                >
                    <Search />
                    {searching ? 'Mencari…' : 'Cari'}
                </Button>
            </div>
            <InputError message={message} />
            {results?.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    Tidak ada siswa yang cocok di lembaga yang Anda kelola.
                </p>
            )}
            {results && results.length > 0 && (
                <ul className="divide-y rounded-md border">
                    {results.map((student) => {
                        const reason = student.linked
                            ? 'Sudah ditautkan'
                            : chosen.includes(student.id)
                              ? 'Sudah dipilih'
                              : student.full
                                ? 'Sudah penuh'
                                : null;

                        return (
                            <li
                                key={student.id}
                                className="flex items-center justify-between gap-2 p-3 text-sm"
                            >
                                <StudentText student={student} />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={reason !== null}
                                    aria-label={`Pilih ${student.name}`}
                                    onClick={() => {
                                        onSelect(student);
                                        setResults(null);
                                        setQuery('');
                                    }}
                                >
                                    {reason ?? 'Pilih'}
                                </Button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
