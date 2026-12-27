import { Form, router } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type HeaderLine = { label: string; value: string };

export type PrintProfileValues = {
    title: string;
    header_lines: HeaderLine[];
    location_code: string;
    city: string;
    left_title: string;
    left_name: string;
    left_number: string;
    right_title: string;
    right_name: string;
    right_number: string;
    footer_note: string;
};

export type PrintProfileData = {
    organization_id: string;
    own: PrintProfileValues | null;
    effective: {
        profile: PrintProfileValues;
        source: 'own' | 'parent' | 'default';
        source_name: string | null;
    };
    max_lines: number;
};

type Option = { value: string; label: string };

const TEXT_FIELDS: {
    name: keyof Omit<PrintProfileValues, 'header_lines'>;
    label: string;
    max: number;
    wide?: boolean;
}[] = [
    { name: 'title', label: 'Judul atas', max: 100, wide: true },
    { name: 'location_code', label: 'No. kode lokasi', max: 40 },
    { name: 'city', label: 'Kota tanda tangan', max: 60 },
    { name: 'left_title', label: 'Penanda tangan kiri — judul', max: 60 },
    { name: 'left_name', label: 'Penanda tangan kiri — nama', max: 100 },
    { name: 'left_number', label: 'Penanda tangan kiri — NIP/NIY', max: 30 },
    { name: 'right_title', label: 'Penanda tangan kanan — judul', max: 60 },
    { name: 'right_name', label: 'Penanda tangan kanan — nama', max: 100 },
    {
        name: 'right_number',
        label: 'Penanda tangan kanan — NIP/NIY',
        max: 30,
    },
    { name: 'footer_note', label: 'Kalimat kaki', max: 300, wide: true },
];

/**
 * Identitas cetak per lembaga (PRD-013 §21.3, OD-IV-75): kepala kartu & penanda tangan KIR format pemerintah. Isian
 * kosong memakai pengaturan induk terdekat, lalu bawaan (ditampilkan sebagai contoh isi).
 */
export function PrintProfilePanel({
    data,
    organizations,
}: {
    data: PrintProfileData;
    organizations: Option[];
}) {
    const own = data.own;
    const fallback = data.effective.profile;
    const [lines, setLines] = useState<HeaderLine[]>(
        own && own.header_lines.length > 0
            ? own.header_lines
            : [{ label: '', value: '' }],
    );
    const sourceText =
        data.effective.source === 'own'
            ? 'Lembaga ini punya pengaturan sendiri.'
            : data.effective.source === 'parent'
              ? `Saat ini memakai pengaturan ${data.effective.source_name}.`
              : 'Saat ini memakai bawaan (nama yayasan & Data resmi lembaga).';

    return (
        <section aria-label="Identitas cetak" className="space-y-3">
            <Heading
                variant="small"
                title="Identitas cetak KIR format pemerintah"
                description="Kepala kartu dan penanda tangan per lembaga. Isian kosong memakai pengaturan induk terdekat, lalu bawaan (contoh isi tampil samar)."
            />
            <div className="grid gap-1.5 sm:max-w-md">
                <Label htmlFor="print-profile-organization">Lembaga</Label>
                <select
                    id="print-profile-organization"
                    className={selectClass}
                    value={data.organization_id}
                    onChange={(event) =>
                        router.get(
                            '/sarpras/pengaturan',
                            { lembaga: event.target.value },
                            { preserveScroll: true, preserveState: false },
                        )
                    }
                >
                    {organizations.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
                <p className="text-xs text-muted-foreground">{sourceText}</p>
            </div>

            <Form
                key={data.organization_id}
                action="/sarpras/pengaturan/identitas-cetak"
                method="post"
                errorBag="printProfile"
                options={{ preserveScroll: true }}
                className="space-y-4 rounded-lg border p-4"
            >
                {({ processing, errors }) => (
                    <>
                        <input
                            type="hidden"
                            name="organization_id"
                            value={data.organization_id}
                        />
                        <div className="grid gap-3 sm:grid-cols-2">
                            {TEXT_FIELDS.map((field) => (
                                <div
                                    key={field.name}
                                    className={`grid gap-1.5 ${field.wide ? 'sm:col-span-2' : ''}`}
                                >
                                    <Label
                                        htmlFor={`print-profile-${field.name}`}
                                    >
                                        {field.label}
                                    </Label>
                                    <Input
                                        id={`print-profile-${field.name}`}
                                        name={field.name}
                                        maxLength={field.max}
                                        defaultValue={own?.[field.name] ?? ''}
                                        placeholder={fallback[field.name]}
                                    />
                                    <InputError message={errors[field.name]} />
                                </div>
                            ))}
                        </div>

                        <fieldset className="space-y-2">
                            <legend className="text-sm font-medium">
                                Baris kepala (maks. {data.max_lines})
                            </legend>
                            <p className="text-xs text-muted-foreground">
                                Mis. Provinsi, Kab./Kota, Bidang, Unit
                                Organisasi, Sub Unit Organisasi, UPB.
                                {fallback.header_lines.length > 0 &&
                                    (own === null ||
                                        own.header_lines.length === 0) &&
                                    ` Kosong = ${fallback.header_lines.map((line) => `${line.label}: ${line.value}`).join(' · ')}.`}
                            </p>
                            {lines.map((line, index) => (
                                <div
                                    key={index}
                                    className="grid grid-cols-[1fr_2fr_auto] gap-2"
                                >
                                    <Input
                                        aria-label={`Label baris ${index + 1}`}
                                        name={`header_lines[${index}][label]`}
                                        maxLength={40}
                                        placeholder="Label"
                                        value={line.label}
                                        onChange={(event) =>
                                            setLines((current) =>
                                                current.map((item, i) =>
                                                    i === index
                                                        ? {
                                                              ...item,
                                                              label: event
                                                                  .target.value,
                                                          }
                                                        : item,
                                                ),
                                            )
                                        }
                                    />
                                    <Input
                                        aria-label={`Isi baris ${index + 1}`}
                                        name={`header_lines[${index}][value]`}
                                        maxLength={100}
                                        placeholder="Isi"
                                        value={line.value}
                                        onChange={(event) =>
                                            setLines((current) =>
                                                current.map((item, i) =>
                                                    i === index
                                                        ? {
                                                              ...item,
                                                              value: event
                                                                  .target.value,
                                                          }
                                                        : item,
                                                ),
                                            )
                                        }
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        aria-label={`Hapus baris ${index + 1}`}
                                        onClick={() =>
                                            setLines((current) =>
                                                current.length === 1
                                                    ? [{ label: '', value: '' }]
                                                    : current.filter(
                                                          (_, i) => i !== index,
                                                      ),
                                            )
                                        }
                                    >
                                        <Minus />
                                    </Button>
                                    <InputError
                                        className="col-span-3"
                                        message={
                                            errors[`header_lines.${index}`]
                                        }
                                    />
                                </div>
                            ))}
                            {lines.length < data.max_lines && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setLines((current) => [
                                            ...current,
                                            { label: '', value: '' },
                                        ])
                                    }
                                >
                                    <Plus />
                                    Tambah baris
                                </Button>
                            )}
                            <InputError message={errors.header_lines} />
                        </fieldset>

                        <Button type="submit" disabled={processing}>
                            Simpan identitas cetak
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}
