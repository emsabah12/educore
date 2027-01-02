import { Search, Star } from 'lucide-react';
import { useState } from 'react';
import type {
    Option,
    StudentManageData,
} from '@/components/academic/student-actions';
import {
    ActionForm,
    Field,
    SelectOptions,
} from '@/components/academic/student-actions';
import type { GuardianHit } from '@/components/academic/guardian-search';
import { GuardianSearch } from '@/components/academic/guardian-search';
import { ConfirmAction } from '@/components/confirm-action';
import { NikField } from '@/components/nik-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/*
 * Form orang tua/wali di detail siswa (AC-1c-b2, PRD-002 §4.5). Semua aturan & hak akses tetap
 * dicek server; pencarian (nama/HP) hanya mencari orang tua/wali yang sudah tercatat.
 */

export type GuardianRow = {
    id: string;
    /** Halaman Master data → Orang tua/wali. */
    membership_id: string;
    /** "Sudah meninggal"/"Tidak diketahui": tidak bisa menjadi kontak utama. */
    life_note: string | null;
    name: string;
    relation: string;
    relation_code: string;
    /** Mis. "Paman"; hanya untuk wali/lainnya. */
    relation_note: string | null;
    gender: string | null;
    gender_code: string | null;
    phone: string | null;
    /** NIK tersamar, mis. "3201 •••• •••• 0001". */
    nik: string | null;
    is_primary: boolean;
    locked: boolean;
    other_students: number;
    /** Persetujuan notifikasi WhatsApp aktif sejak (PRD-010 DM-16), null = belum. */
    whatsapp_since: string | null;
};

/** Hubungan + keterangannya ("Paman") bila bukan ayah/ibu. */
export function RelationFields({
    prefix,
    options,
    errors,
    relation = '',
    note = '',
}: {
    prefix: string;
    options: Option[];
    errors: Record<string, string | undefined>;
    relation?: string;
    note?: string;
}) {
    const [value, setValue] = useState(relation);

    return (
        <>
            <Field
                id={`${prefix}-relation`}
                label="Hubungan dengan siswa"
                required
                error={errors.relation}
            >
                <SelectOptions
                    id={`${prefix}-relation`}
                    name="relation"
                    options={options}
                    placeholder="Pilih hubungan"
                    defaultValue={relation}
                    onChange={setValue}
                    required
                />
            </Field>
            {acceptsRelationNote(value) && (
                <Field
                    id={`${prefix}-relation-note`}
                    label="Keterangan hubungan"
                    error={errors.relation_note}
                >
                    <Input
                        id={`${prefix}-relation-note`}
                        name="relation_note"
                        defaultValue={note}
                        maxLength={50}
                        placeholder="mis. Paman, Kakek"
                    />
                </Field>
            )}
        </>
    );
}

export const acceptsRelationNote = (relation: string) =>
    relation === 'WALI' || relation === 'LAINNYA';

const checkboxClass = 'size-4 rounded border-input accent-foreground';

// ── Tambah ───────────────────────────────────────────────────────────────────

export function AddGuardianForm({
    studentId,
    manage,
    onDone,
}: {
    studentId: string;
    manage: StudentManageData;
    onDone: () => void;
}) {
    const [mode, setMode] = useState<'baru' | 'ada'>('baru');

    return (
        <ActionForm
            title="Tambah orang tua/wali"
            action={`/siswa/${studentId}/orang-tua`}
            errorBag="addGuardian"
            submitLabel="Simpan orang tua/wali"
            onDone={onDone}
            note="Orang tua/wali yang sudah tercatat (mis. orang tua kakaknya) cukup dicari, tidak perlu diinput ulang. Satu nomor HP hanya untuk satu orang tua/wali."
        >
            {(errors) => (
                <>
                    <input type="hidden" name="mode" value={mode} />
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] gap-2 sm:col-span-2">
                        <Button
                            type="button"
                            variant={mode === 'baru' ? 'default' : 'outline'}
                            onClick={() => setMode('baru')}
                            aria-pressed={mode === 'baru'}
                        >
                            Orang baru
                        </Button>
                        <Button
                            type="button"
                            variant={mode === 'ada' ? 'default' : 'outline'}
                            onClick={() => setMode('ada')}
                            aria-pressed={mode === 'ada'}
                        >
                            <Search />
                            Orang yang sudah ada
                        </Button>
                    </div>

                    {mode === 'baru' ? (
                        <>
                            <Field
                                id="ag-name"
                                label="Nama orang tua/wali"
                                required
                                error={errors.name}
                            >
                                <Input
                                    id="ag-name"
                                    name="name"
                                    maxLength={200}
                                    required
                                />
                            </Field>
                            <Field
                                id="ag-gender"
                                label="Jenis kelamin"
                                error={errors.gender}
                            >
                                <SelectOptions
                                    id="ag-gender"
                                    name="gender"
                                    options={manage.options.genders}
                                    placeholder="Tidak diisi"
                                />
                            </Field>
                            <Field
                                id="ag-phone"
                                label="Nomor HP"
                                error={errors.phone}
                            >
                                <Input
                                    id="ag-phone"
                                    name="phone"
                                    type="tel"
                                    inputMode="tel"
                                    maxLength={25}
                                />
                            </Field>
                            <NikField
                                id="ag-nik"
                                required={false}
                                birthDate=""
                                gender=""
                                error={errors.nik}
                                hint="Opsional. Bila NIK sudah tercatat, orang yang sama dipakai ulang."
                            />
                        </>
                    ) : (
                        <ExistingGuardianPicker
                            studentId={studentId}
                            errors={errors}
                        />
                    )}

                    <RelationFields
                        prefix="ag"
                        options={manage.options.relations}
                        errors={errors}
                    />
                    <label className="flex items-center gap-2 text-sm sm:col-span-2">
                        <input
                            type="checkbox"
                            name="make_primary"
                            value="1"
                            className={checkboxClass}
                        />
                        Jadikan kontak utama (bila siswa belum punya kontak
                        utama, otomatis menjadi kontak utama)
                    </label>
                </>
            )}
        </ActionForm>
    );
}

/**
 * Pilih orang tua/wali yang sudah tercatat (nama atau HP). Hanya ID orangnya yang dikirim; server
 * memeriksa ulang bahwa ia orang tua/wali aktif di yayasan ini.
 */
function ExistingGuardianPicker({
    studentId,
    errors,
}: {
    studentId: string;
    errors: Record<string, string | undefined>;
}) {
    const [selected, setSelected] = useState<GuardianHit | null>(null);

    return (
        <div className="sm:col-span-2">
            <input
                type="hidden"
                name="membership_id"
                value={selected?.membership_id ?? ''}
            />
            <GuardianSearch
                id="ag-search"
                url={`/siswa/${studentId}/orang-tua/cari`}
                selected={selected}
                onSelect={setSelected}
                error={errors.membership_id}
            />
        </div>
    );
}

// ── Ubah ─────────────────────────────────────────────────────────────────────

export function EditGuardianForm({
    studentId,
    guardian,
    manage,
    onDone,
}: {
    studentId: string;
    guardian: GuardianRow;
    manage: StudentManageData;
    onDone: () => void;
}) {
    const note = guardian.locked
        ? 'Orang ini juga tercatat sebagai pegawai atau siswa, jadi data dirinya diubah dari menu Pegawai/Siswa. Di sini hanya hubungannya yang bisa diubah.'
        : guardian.other_students > 0
          ? `Orang ini juga orang tua/wali ${guardian.other_students} siswa lain. Perubahan nama, jenis kelamin, dan HP ikut berlaku di sana.`
          : 'Kolom yang dikosongkan berarti datanya dihapus.';

    return (
        <ActionForm
            title={`Ubah ${guardian.name}`}
            action={`/siswa/${studentId}/orang-tua/${guardian.id}`}
            method="patch"
            errorBag="editGuardian"
            submitLabel="Simpan"
            onDone={onDone}
            note={note}
        >
            {(errors) => (
                <>
                    <RelationFields
                        prefix="eg"
                        options={manage.options.relations}
                        errors={errors}
                        relation={guardian.relation_code}
                        note={guardian.relation_note ?? ''}
                    />
                    {!guardian.locked && (
                        <>
                            <Field
                                id="eg-name"
                                label="Nama"
                                required
                                error={errors.name}
                            >
                                <Input
                                    id="eg-name"
                                    name="name"
                                    defaultValue={guardian.name}
                                    maxLength={200}
                                    required
                                />
                            </Field>
                            <Field
                                id="eg-gender"
                                label="Jenis kelamin"
                                error={errors.gender}
                            >
                                <SelectOptions
                                    id="eg-gender"
                                    name="gender"
                                    options={manage.options.genders}
                                    placeholder="Tidak diisi"
                                    defaultValue={guardian.gender_code ?? ''}
                                />
                            </Field>
                            <Field
                                id="eg-phone"
                                label="Nomor HP"
                                error={errors.phone}
                            >
                                <Input
                                    id="eg-phone"
                                    name="phone"
                                    type="tel"
                                    inputMode="tel"
                                    defaultValue={guardian.phone ?? ''}
                                    maxLength={25}
                                />
                            </Field>
                            {/* NIK lengkap tidak dikirim ke browser: kosong = tetap. */}
                            <NikField
                                id="eg-nik"
                                required={false}
                                birthDate=""
                                gender=""
                                error={errors.nik}
                                hint={
                                    guardian.nik
                                        ? `Tercatat: ${guardian.nik}. Kosongkan bila tidak diubah; isi untuk memperbaiki.`
                                        : 'Opsional.'
                                }
                            />
                        </>
                    )}
                </>
            )}
        </ActionForm>
    );
}

// ── Lepas ────────────────────────────────────────────────────────────────────

export function UnlinkGuardianForm({
    studentId,
    guardian,
    others,
    onDone,
}: {
    studentId: string;
    guardian: GuardianRow;
    others: GuardianRow[];
    onDone: () => void;
}) {
    const needsReplacement = guardian.is_primary && others.length > 0;

    return (
        <ActionForm
            title={`Lepas ${guardian.name} dari siswa ini`}
            action={`/siswa/${studentId}/orang-tua/${guardian.id}`}
            method="delete"
            errorBag="unlinkGuardian"
            submitLabel="Lepas"
            destructive
            onDone={onDone}
            note="Hanya tautannya ke siswa ini yang dihapus. Data orangnya tetap tersimpan (mis. bila juga orang tua siswa lain)."
        >
            {(errors) =>
                needsReplacement ? (
                    <Field
                        id="ug-primary"
                        label="Kontak utama pengganti"
                        required
                        error={errors.new_primary_id}
                        className="sm:col-span-2"
                    >
                        <SelectOptions
                            id="ug-primary"
                            name="new_primary_id"
                            options={others.map((other) => ({
                                value: other.id,
                                label: `${other.name} (${other.relation})`,
                            }))}
                            placeholder="Pilih pengganti"
                            defaultValue={
                                others.length === 1 ? others[0].id : ''
                            }
                            required
                        />
                    </Field>
                ) : (
                    <p className="text-sm sm:col-span-2">
                        {guardian.is_primary
                            ? 'Siswa ini tidak akan punya kontak utama sampai orang tua/wali baru ditambahkan.'
                            : 'Kontak utama siswa tidak berubah.'}
                    </p>
                )
            }
        </ActionForm>
    );
}

// ── Kontak utama ─────────────────────────────────────────────────────────────

export function MakePrimaryButton({
    studentId,
    guardian,
}: {
    studentId: string;
    guardian: GuardianRow;
}) {
    return (
        <ConfirmAction
            trigger={
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    className="w-full"
                >
                    <Star />
                    Jadikan kontak utama
                </Button>
            }
            title={`Jadikan ${guardian.name} kontak utama?`}
            description="Kontak utama dihubungi lebih dulu untuk urusan siswa ini."
            action={`/siswa/${studentId}/orang-tua/${guardian.id}/kontak-utama`}
            confirmLabel="Jadikan kontak utama"
            destructive={false}
            errorBag="primaryGuardian"
        />
    );
}
