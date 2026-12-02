import { Head } from '@inertiajs/react';
import { CircleAlert, CircleCheck, CircleX, SearchX } from 'lucide-react';

type State =
    | 'BERLAKU'
    | 'TERLAMBAT'
    | 'SELESAI'
    | 'KEDALUWARSA'
    | 'BELUM_DISETUJUI'
    | 'TIDAK_BERLAKU';

type VerifiedPermit = {
    state: State;
    kind_label: string;
    tenant: string;
    organization: string;
    dormitory: string;
    /** Nama santri disamarkan, mis. "Ahm** Fau**". */
    student: string;
    planned_out_at: string;
    planned_return_at: string;
};

const stamp = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

const green =
    'border-green-600/40 bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-100';
const amber =
    'border-amber-600/40 bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-100';
const red =
    'border-destructive/40 bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100';
const grey = 'border-border bg-muted text-foreground';

const STATES: Record<
    State,
    { title: string; text: string; tone: string; icon: typeof CircleCheck }
> = {
    BERLAKU: {
        title: 'ASLI dan berlaku',
        text: 'Izin ini sudah disetujui pengurus asrama.',
        tone: green,
        icon: CircleCheck,
    },
    TERLAMBAT: {
        title: 'ASLI, lewat jam kembali',
        text: 'Santri ini seharusnya sudah kembali ke asrama. Hubungi pengurus asrama.',
        tone: amber,
        icon: CircleAlert,
    },
    SELESAI: {
        title: 'Sudah selesai',
        text: 'Santri sudah tercatat kembali ke asrama. Surat ini tidak berlaku lagi.',
        tone: grey,
        icon: CircleCheck,
    },
    KEDALUWARSA: {
        title: 'Tidak berlaku lagi',
        text: 'Masa izin sudah lewat dan santri tidak tercatat berangkat.',
        tone: red,
        icon: CircleX,
    },
    BELUM_DISETUJUI: {
        title: 'Belum disetujui',
        text: 'Izin ini masih menunggu persetujuan. Santri belum boleh keluar.',
        tone: red,
        icon: CircleX,
    },
    TIDAK_BERLAKU: {
        title: 'TIDAK berlaku',
        text: 'Izin ini ditolak atau dibatalkan oleh pengurus asrama.',
        tone: red,
        icon: CircleX,
    },
};

/**
 * Cek keaslian surat izin santri dari QR (PRD-010 DM-9b). Terbuka tanpa login; hanya data ringkas.
 */
export default function VerifyPermit({
    permit,
}: {
    permit: VerifiedPermit | null;
}) {
    if (permit === null) {
        return (
            <>
                <Head title="Surat izin tidak ditemukan">
                    <meta name="robots" content="noindex, nofollow" />
                </Head>
                <div className="space-y-3 text-center">
                    <SearchX className="mx-auto size-12 text-muted-foreground" />
                    <p className="text-lg font-semibold">
                        Surat izin tidak ditemukan
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Kode pada QR ini tidak terdaftar. Surat ini kemungkinan
                        bukan dari asrama. Hubungi pengurus asrama.
                    </p>
                </div>
            </>
        );
    }

    const view = STATES[permit.state];
    const Icon = view.icon;

    return (
        <>
            <Head title="Cek surat izin">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="space-y-5">
                <div
                    className={`flex items-center gap-3 rounded-lg border p-4 ${view.tone}`}
                >
                    <Icon className="size-8 shrink-0" />
                    <div>
                        <p className="text-lg font-bold">{view.title}</p>
                        <p className="text-sm">{view.text}</p>
                    </div>
                </div>

                <dl className="grid grid-cols-[7.5rem_1fr] gap-x-3 gap-y-2 text-sm">
                    <dt className="text-muted-foreground">Jenis</dt>
                    <dd className="font-medium">{permit.kind_label}</dd>
                    <dt className="text-muted-foreground">Santri</dt>
                    <dd>{permit.student}</dd>
                    <dt className="text-muted-foreground">Asrama</dt>
                    <dd>
                        {permit.dormitory}
                        <span className="block text-xs text-muted-foreground">
                            {permit.organization} · {permit.tenant}
                        </span>
                    </dd>
                    <dt className="text-muted-foreground">Keluar</dt>
                    <dd>{stamp.format(new Date(permit.planned_out_at))}</dd>
                    <dt className="text-muted-foreground">Wajib kembali</dt>
                    <dd className="font-semibold">
                        {stamp.format(new Date(permit.planned_return_at))}
                    </dd>
                </dl>

                <p className="text-xs text-muted-foreground">
                    Cocokkan nama dan jam pada surat yang Anda pegang. Bila
                    berbeda, surat itu tidak sah.
                </p>
            </div>
        </>
    );
}

VerifyPermit.layout = {
    title: 'Cek surat izin santri',
    description: 'Surat izin keluar/pulang asrama',
};
