import { Head } from '@inertiajs/react';
import { CircleCheck, CircleX, SearchX } from 'lucide-react';

type VerifiedDocument = {
    type: string;
    number: string;
    tenant: string;
    organization: string;
    date: string;
    amount: number;
    /** Nama siswa disamarkan, mis. "Ahm** Fau**". */
    student: string;
    status: 'SAH' | 'BATAL';
};

const rupiah = new Intl.NumberFormat('id-ID');
const longDate = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long' });

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return longDate.format(new Date(year, month - 1, day));
}

/**
 * Cek keaslian kuitansi / slip tabungan dari QR (UX-4a). Terbuka tanpa login; hanya data ringkas.
 */
export default function VerifyDocument({
    document,
}: {
    document: VerifiedDocument | null;
}) {
    if (document === null) {
        return (
            <>
                <Head title="Dokumen tidak ditemukan">
                    <meta name="robots" content="noindex, nofollow" />
                </Head>
                <div className="space-y-3 text-center">
                    <SearchX className="mx-auto size-12 text-muted-foreground" />
                    <p className="text-lg font-semibold">
                        Dokumen tidak ditemukan
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Kode pada QR ini tidak terdaftar. Kuitansi atau slip ini
                        kemungkinan bukan dari sekolah. Tanyakan ke bendahara
                        sekolah.
                    </p>
                </div>
            </>
        );
    }

    const valid = document.status === 'SAH';

    return (
        <>
            <Head title={`Cek ${document.number}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="space-y-5">
                <div
                    className={
                        valid
                            ? 'flex items-center gap-3 rounded-lg border border-green-600/40 bg-green-50 p-4 text-green-900 dark:bg-green-950 dark:text-green-100'
                            : 'flex items-center gap-3 rounded-lg border border-destructive/40 bg-red-50 p-4 text-red-900 dark:bg-red-950 dark:text-red-100'
                    }
                >
                    {valid ? (
                        <CircleCheck className="size-8 shrink-0" />
                    ) : (
                        <CircleX className="size-8 shrink-0" />
                    )}
                    <div>
                        <p className="text-lg font-bold">
                            {valid ? 'ASLI dan berlaku' : 'DIBATALKAN'}
                        </p>
                        <p className="text-sm">
                            {valid
                                ? 'Dokumen ini tercatat di sistem sekolah.'
                                : 'Dokumen ini tercatat, tetapi sudah dibatalkan oleh sekolah.'}
                        </p>
                    </div>
                </div>

                <dl className="grid grid-cols-[7.5rem_1fr] gap-x-3 gap-y-2 text-sm">
                    <dt className="text-muted-foreground">Jenis</dt>
                    <dd className="font-medium">{document.type}</dd>
                    <dt className="text-muted-foreground">Nomor</dt>
                    <dd className="font-mono break-all">{document.number}</dd>
                    <dt className="text-muted-foreground">Lembaga</dt>
                    <dd>
                        {document.organization}
                        <span className="block text-xs text-muted-foreground">
                            {document.tenant}
                        </span>
                    </dd>
                    <dt className="text-muted-foreground">Tanggal</dt>
                    <dd>{formatDate(document.date)}</dd>
                    <dt className="text-muted-foreground">Siswa</dt>
                    <dd>{document.student}</dd>
                    <dt className="text-muted-foreground">Jumlah</dt>
                    <dd className="text-base font-semibold tabular-nums">
                        Rp {rupiah.format(document.amount)}
                    </dd>
                </dl>

                <p className="text-xs text-muted-foreground">
                    Cocokkan nomor, tanggal, dan jumlah dengan kertas yang Anda
                    pegang. Bila berbeda, dokumen itu tidak sah.
                </p>
            </div>
        </>
    );
}

VerifyDocument.layout = {
    title: 'Cek keaslian dokumen',
    description: 'Kuitansi dan slip tabungan sekolah',
};
