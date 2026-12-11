import { Head } from '@inertiajs/react';
import { CircleCheck, CircleX, SearchX } from 'lucide-react';

type VerifiedCard = {
    valid: boolean;
    reason: string | null;
    kind: string;
    tenant: string;
    organization: string;
    /** Nama pemegang disamarkan, mis. "Ahm** Fau**". */
    holder: string;
    detail_label: string | null;
    detail: string | null;
    valid_until: string;
};

const longDate = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long' });

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return longDate.format(new Date(year, month - 1, day));
}

/**
 * Cek keaslian kartu siswa/santri & pegawai dari QR (PRD-012 KT-2). Terbuka tanpa login; hanya data ringkas,
 * tanpa foto, NIK, NISN, alamat, atau nomor HP.
 */
export default function VerifyCard({ card }: { card: VerifiedCard | null }) {
    if (card === null) {
        return (
            <>
                <Head title="Kartu tidak ditemukan">
                    <meta name="robots" content="noindex, nofollow" />
                </Head>
                <div className="space-y-3 text-center">
                    <SearchX className="mx-auto size-12 text-muted-foreground" />
                    <p className="text-lg font-semibold">
                        Kartu tidak ditemukan
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Kode pada QR ini tidak terdaftar. Kartu ini kemungkinan
                        bukan dari sekolah. Tanyakan ke tata usaha sekolah.
                    </p>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Cek kartu">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="space-y-5">
                <div
                    className={
                        card.valid
                            ? 'flex items-center gap-3 rounded-lg border border-green-600/40 bg-green-50 p-4 text-green-900 dark:bg-green-950 dark:text-green-100'
                            : 'flex items-center gap-3 rounded-lg border border-destructive/40 bg-red-50 p-4 text-red-900 dark:bg-red-950 dark:text-red-100'
                    }
                >
                    {card.valid ? (
                        <CircleCheck className="size-8 shrink-0" />
                    ) : (
                        <CircleX className="size-8 shrink-0" />
                    )}
                    <div>
                        <p className="text-lg font-bold">
                            {card.valid ? 'ASLI dan berlaku' : 'TIDAK BERLAKU'}
                        </p>
                        <p className="text-sm">
                            {card.valid
                                ? 'Kartu ini tercatat di sistem sekolah.'
                                : card.reason}
                        </p>
                    </div>
                </div>

                <dl className="grid grid-cols-[7.5rem_1fr] gap-x-3 gap-y-2 text-sm">
                    <dt className="text-muted-foreground">Jenis</dt>
                    <dd className="font-medium">{card.kind}</dd>
                    <dt className="text-muted-foreground">Nama</dt>
                    <dd>{card.holder}</dd>
                    <dt className="text-muted-foreground">Lembaga</dt>
                    <dd>
                        {card.organization}
                        <span className="block text-xs text-muted-foreground">
                            {card.tenant}
                        </span>
                    </dd>
                    {card.detail_label && card.detail && (
                        <>
                            <dt className="text-muted-foreground">
                                {card.detail_label}
                            </dt>
                            <dd>{card.detail}</dd>
                        </>
                    )}
                    <dt className="text-muted-foreground">Berlaku s.d.</dt>
                    <dd>{formatDate(card.valid_until)}</dd>
                </dl>

                <p className="text-xs text-muted-foreground">
                    Cocokkan nama, lembaga, dan masa berlaku dengan kartu yang
                    Anda pegang. Bila berbeda, kartu itu tidak sah.
                </p>
            </div>
        </>
    );
}

VerifyCard.layout = {
    title: 'Cek keaslian kartu',
    description: 'Kartu siswa/santri dan pegawai sekolah',
};
