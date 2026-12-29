import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type PartnerFields = {
    name: string;
    contact_name: string;
    phone: string;
    bank_name: string;
    account_number: string;
    account_holder: string;
    address: string | null;
    email: string | null;
    note: string | null;
};

type Field = {
    name: keyof PartnerFields;
    label: string;
    maxLength: number;
    required: boolean;
    placeholder?: string;
    inputMode?: 'tel' | 'numeric' | 'email';
};

const FIELDS: Field[] = [
    {
        name: 'name',
        label: 'Nama usaha',
        maxLength: 100,
        required: true,
        placeholder: 'mis. Laundry Berkah',
    },
    {
        name: 'contact_name',
        label: 'Penanggung jawab',
        maxLength: 100,
        required: true,
    },
    {
        name: 'phone',
        label: 'Nomor HP',
        maxLength: 30,
        required: true,
        inputMode: 'tel',
    },
    { name: 'bank_name', label: 'Bank', maxLength: 60, required: true },
    {
        name: 'account_number',
        label: 'Nomor rekening',
        maxLength: 40,
        required: true,
        inputMode: 'numeric',
    },
    {
        name: 'account_holder',
        label: 'Nama pemilik rekening',
        maxLength: 100,
        required: true,
    },
    { name: 'address', label: 'Alamat', maxLength: 300, required: false },
    {
        name: 'email',
        label: 'Email',
        maxLength: 150,
        required: false,
        inputMode: 'email',
    },
    { name: 'note', label: 'Catatan', maxLength: 300, required: false },
];

/** Form tambah & ubah data mitra (PRD-015 §4–§5). */
export function PartnerForm({
    action,
    method,
    errorBag,
    partner,
    submitLabel,
    onDone,
}: {
    action: string;
    method: 'post' | 'patch';
    errorBag: string;
    partner?: PartnerFields;
    submitLabel: string;
    onDone: () => void;
}) {
    return (
        <Form
            action={action}
            method={method}
            errorBag={errorBag}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-5"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-4 sm:grid-cols-2">
                        {FIELDS.map((field) => (
                            <div
                                key={field.name}
                                className="grid content-start gap-1.5"
                            >
                                <Label htmlFor={`partner-${field.name}`}>
                                    {field.label}
                                    {!field.required && ' (opsional)'}
                                </Label>
                                <Input
                                    id={`partner-${field.name}`}
                                    name={field.name}
                                    defaultValue={partner?.[field.name] ?? ''}
                                    maxLength={field.maxLength}
                                    placeholder={field.placeholder}
                                    inputMode={field.inputMode}
                                    required={field.required}
                                />
                                <InputError message={errors[field.name]} />
                            </div>
                        ))}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={processing}>
                            {submitLabel}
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
