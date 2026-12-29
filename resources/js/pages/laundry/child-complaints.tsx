import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { Option } from '@/components/laundry/option-select';
import { selectClass } from '@/components/native-select';
import {
    ComplaintBadge,
    Quote,
    TextAreaField,
} from '@/components/partner/complaint-parts';
import type { ComplaintStatus } from '@/components/partner/complaint-parts';
import { formatDate } from '@/components/partner/settlement-parts';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Props = {
    student: { id: string; name: string };
    partners: Option[];
    complaints: {
        id: string;
        partner: string;
        body: string;
        status: ComplaintStatus;
        status_label: string;
        created_on: string;
        response: string | null;
        reject_reason: string | null;
    }[];
};

/** Anak saya → Komplain laundry (PRD-015 §8a, MT-3) untuk orang tua/wali. */
export default function ChildComplaints({
    student,
    partners,
    complaints,
}: Props) {
    // Kunci baru mengosongkan form sesudah terkirim.
    const [formKey, setFormKey] = useState(0);

    return (
        <>
            <Head title={`Komplain laundry — ${student.name}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href={`/anak-saya/${student.id}`}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali
                </Link>
                <Heading
                    title="Komplain laundry"
                    description={`Untuk layanan laundry ${student.name}. Pesantren memeriksa dulu, lalu meneruskannya ke mitra tanpa menyebut nama Anda.`}
                />

                {partners.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        {student.name} sedang tidak memakai laundry, jadi
                        komplain baru tidak bisa dikirim.
                    </p>
                ) : (
                    <Form
                        key={formKey}
                        action={`/anak-saya/${student.id}/komplain-laundry`}
                        method="post"
                        errorBag="complaint"
                        options={{ preserveScroll: true }}
                        onSuccess={() => setFormKey((key) => key + 1)}
                        className="space-y-4 rounded-xl border p-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="partner">
                                        Mitra laundry
                                    </Label>
                                    <select
                                        id="partner"
                                        name="partner"
                                        className={selectClass}
                                        defaultValue={partners[0].value}
                                    >
                                        {partners.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.partner} />
                                </div>
                                <TextAreaField
                                    id="body"
                                    name="body"
                                    label="Apa yang terjadi?"
                                    max={500}
                                    hint={`Nama ${student.name} akan terlihat oleh mitra supaya bisa ditelusuri. 10–500 karakter.`}
                                    error={errors.body}
                                />
                                <div className="flex justify-end">
                                    <Button type="submit" disabled={processing}>
                                        Kirim komplain
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                )}

                <section aria-labelledby="history-title" className="space-y-3">
                    <h2 id="history-title" className="font-medium">
                        Komplain yang Anda kirim
                    </h2>
                    {complaints.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                            Belum ada.
                        </p>
                    ) : (
                        <ul className="space-y-3">
                            {complaints.map((row) => (
                                <li
                                    key={row.id}
                                    className="space-y-3 rounded-xl border p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <p className="text-sm break-words text-muted-foreground">
                                            {row.partner} ·{' '}
                                            {formatDate(row.created_on)}
                                        </p>
                                        <ComplaintBadge
                                            status={row.status}
                                            label={row.status_label}
                                        />
                                    </div>
                                    <Quote>{row.body}</Quote>
                                    {row.response && (
                                        <Quote title="Tanggapan mitra">
                                            {row.response}
                                        </Quote>
                                    )}
                                    {row.reject_reason && (
                                        <p className="text-sm break-words text-destructive">
                                            Ditolak: {row.reject_reason}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}
