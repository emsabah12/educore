import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Pager } from '@/components/laundry/list-controls';
import {
    ComplaintBadge,
    Quote,
    TextAreaField,
} from '@/components/partner/complaint-parts';
import type { ComplaintStatus } from '@/components/partner/complaint-parts';
import { formatDate } from '@/components/partner/settlement-parts';
import { Button } from '@/components/ui/button';

type Row = {
    id: string;
    organization: string;
    kind_label: string;
    student: string | null;
    body: string;
    status: ComplaintStatus;
    status_label: string;
    forwarded_on: string | null;
    response: string | null;
    responded_on: string | null;
    closed_on: string | null;
};

type Props = {
    complaints: {
        rows: Row[];
        total: number;
        page: number;
        last_page: number;
    };
    responseMax: number;
};

/** Usaha saya → Komplain (PRD-015 §8a, MT-3): penanggung jawab mitra menanggapi yang diteruskan pesantren. */
export default function MyComplaints({ complaints, responseMax }: Props) {
    const [answering, setAnswering] = useState<Row | null>(null);

    return (
        <>
            <Head title="Komplain" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Heading
                    title="Komplain"
                    description="Komplain tentang usaha Anda yang sudah diperiksa pesantren. Tanggapan Anda dibaca pesantren dan pelapor."
                />

                {complaints.rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        Belum ada komplain.
                    </p>
                ) : (
                    <ul className="space-y-3">
                        {complaints.rows.map((row) => (
                            <li
                                key={row.id}
                                className="space-y-3 rounded-xl border p-4"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <p className="min-w-0 text-sm break-words text-muted-foreground">
                                        {[
                                            row.kind_label,
                                            row.organization,
                                            row.forwarded_on &&
                                                formatDate(row.forwarded_on),
                                            row.student &&
                                                `Santri: ${row.student}`,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                    <ComplaintBadge
                                        status={
                                            row.status === 'DITERUSKAN'
                                                ? 'BARU'
                                                : row.status === 'DITANGGAPI'
                                                  ? 'DITERUSKAN'
                                                  : row.status
                                        }
                                        label={row.status_label}
                                    />
                                </div>
                                <Quote>{row.body}</Quote>
                                {row.response && (
                                    <Quote
                                        title="Tanggapan Anda"
                                        date={row.responded_on}
                                    >
                                        {row.response}
                                    </Quote>
                                )}
                                {row.status === 'DITERUSKAN' && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => setAnswering(row)}
                                    >
                                        Tanggapi
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pager
                    page={complaints.page}
                    lastPage={complaints.last_page}
                    onChange={(page) =>
                        router.get('/usaha-saya/komplain', { halaman: page })
                    }
                />
            </div>

            <FormDialog
                open={answering !== null}
                onOpenChange={(open) => !open && setAnswering(null)}
                title="Tanggapi komplain"
                description="Tanggapan hanya bisa dikirim sekali."
            >
                {answering && (
                    <Form
                        action={`/usaha-saya/komplain/${answering.id}/tanggapi`}
                        method="post"
                        errorBag={`respond-${answering.id}`}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setAnswering(null)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Quote>{answering.body}</Quote>
                                <TextAreaField
                                    id="response"
                                    name="response"
                                    label="Tanggapan"
                                    max={responseMax}
                                    error={errors.response}
                                />
                                <InputError message={errors.form} />
                                <div className="flex justify-end">
                                    <Button type="submit" disabled={processing}>
                                        Kirim tanggapan
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                )}
            </FormDialog>
        </>
    );
}
