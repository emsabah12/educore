import { CircleAlert } from 'lucide-react';
import {
    ActionForm,
    Field,
    SelectOptions,
    type Option,
    type StudentManageData,
} from '@/components/academic/student-actions';
import { Input } from '@/components/ui/input';

/** Data pelengkap siswa (PRD-002 §29.1, AC-16a-1). Nomor dokumen tersamar. */
export type StudentSupplement = {
    /** Email kontak, bukan email akun login. */
    email: string | null;
    religion: string | null;
    address: string | null;
    family_card: string | null;
    birth_certificate: string | null;
    aid_card: string | null;
    child_order: number | null;
    sibling_count: number | null;
    residence: string | null;
    /** Tempat tinggal diambil dari data asrama. */
    residence_automatic: boolean;
    uniform_size: string | null;
    /** Isian yang dibutuhkan pelaporan tetapi masih kosong. */
    missing: string[];
};

/** Tanda "Data belum lengkap" beserta isian yang kosong; tidak menghalangi proses apa pun. */
export function MissingData({ missing }: { missing: string[] }) {
    if (missing.length === 0) {
        return null;
    }

    return (
        <div className="flex gap-2 rounded-md border border-amber-500/50 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
            <CircleAlert className="mt-0.5 size-4 shrink-0" />
            <p>
                <span className="font-medium">
                    Data belum lengkap ({missing.length}):
                </span>{' '}
                {missing.join(', ')}.
            </p>
        </div>
    );
}

type TextField = {
    name: string;
    label: string;
    numeric?: boolean;
    maxLength: number;
    placeholder?: string;
};

const ADDRESS: TextField[] = [
    { name: 'address_rt', label: 'RT', numeric: true, maxLength: 3 },
    { name: 'address_rw', label: 'RW', numeric: true, maxLength: 3 },
    { name: 'village', label: 'Desa/kelurahan', maxLength: 100 },
    { name: 'district', label: 'Kecamatan', maxLength: 100 },
    { name: 'regency', label: 'Kabupaten/kota', maxLength: 100 },
    { name: 'province', label: 'Provinsi', maxLength: 100 },
    { name: 'postal_code', label: 'Kode pos', numeric: true, maxLength: 5 },
];

const FAMILY: TextField[] = [
    {
        name: 'family_card',
        label: 'No. KK',
        numeric: true,
        maxLength: 22,
        placeholder: '16 angka sesuai Kartu Keluarga',
    },
    { name: 'birth_certificate', label: 'Nomor akta lahir', maxLength: 50 },
    { name: 'child_order', label: 'Anak ke-', numeric: true, maxLength: 2 },
    {
        name: 'sibling_count',
        label: 'Jumlah saudara kandung',
        numeric: true,
        maxLength: 2,
        placeholder: '0 bila tidak ada',
    },
];

export function SupplementForm({
    studentId,
    values,
    options,
    livesInDormitory,
    onDone,
}: {
    studentId: string;
    values: Record<string, string>;
    options: StudentManageData['options'];
    livesInDormitory: boolean;
    onDone: () => void;
}) {
    return (
        <ActionForm
            title="Ubah data pelengkap"
            action={`/siswa/${studentId}/data-pelengkap`}
            method="patch"
            errorBag="studentSupplement"
            submitLabel="Simpan data pelengkap"
            onDone={onDone}
            note="Semua isian opsional; yang dikosongkan berarti dihapus. Jalan/dusun diisi di Ubah data diri, sekolah asal di tab Pendaftaran."
        >
            {(errors) => {
                const text = (field: TextField) => (
                    <Field
                        key={field.name}
                        id={`ss-${field.name}`}
                        label={field.label}
                        error={errors[field.name]}
                    >
                        <Input
                            id={`ss-${field.name}`}
                            name={field.name}
                            defaultValue={values[field.name] ?? ''}
                            inputMode={field.numeric ? 'numeric' : undefined}
                            maxLength={field.maxLength}
                            placeholder={field.placeholder}
                            autoComplete="off"
                        />
                    </Field>
                );
                const select = (
                    name: string,
                    label: string,
                    choices: Option[],
                ) => (
                    <Field id={`ss-${name}`} label={label} error={errors[name]}>
                        <SelectOptions
                            id={`ss-${name}`}
                            name={name}
                            options={choices}
                            placeholder="Belum diisi"
                            defaultValue={values[name] ?? ''}
                        />
                        {name === 'residence_type' && livesInDormitory && (
                            <p className="text-xs text-muted-foreground">
                                Saat ini tercatat tinggal di asrama, jadi yang
                                dipakai Asrama. Isian ini berlaku bila ia keluar
                                dari asrama.
                            </p>
                        )}
                    </Field>
                );

                return (
                    <>
                        {select('religion', 'Agama', options.religions)}
                        {select(
                            'residence_type',
                            'Tempat tinggal',
                            options.residences,
                        )}
                        <Heading>Alamat</Heading>
                        {ADDRESS.map(text)}
                        <Heading>Keluarga &amp; dokumen</Heading>
                        {FAMILY.map(text)}
                        <Heading>Lainnya</Heading>
                        {text({
                            name: 'contact_email',
                            label: 'Email siswa',
                            maxLength: 150,
                            placeholder: 'Bila punya; hanya kontak',
                        })}
                        {text({
                            name: 'aid_card',
                            label: 'Nomor KIP',
                            maxLength: 30,
                            placeholder: 'Bila punya',
                        })}
                        {select(
                            'uniform_size',
                            'Ukuran seragam',
                            options.uniformSizes,
                        )}
                    </>
                );
            }}
        </ActionForm>
    );
}

function Heading({ children }: { children: React.ReactNode }) {
    return (
        <h3 className="border-t pt-3 text-sm font-semibold sm:col-span-2">
            {children}
        </h3>
    );
}
