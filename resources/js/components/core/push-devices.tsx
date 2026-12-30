import { router } from '@inertiajs/react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    canInstall,
    currentSubscription,
    isIos,
    isStandalone,
    promptInstall,
    pushSupported,
    subscribeInstallPrompt,
    subscribePush,
} from '@/lib/pwa';

export type PushSettings = {
    publicKey: string | null;
    devices: { id: string; label: string; since: string; current: boolean }[];
};

/** Keadaan browser ini; `null` = masih diperiksa. */
type Browser = 'needs-install' | 'unsupported' | 'denied' | 'off' | 'on';

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

async function inspectBrowser(): Promise<Browser> {
    if (!pushSupported()) {
        return isIos() && !isStandalone() ? 'needs-install' : 'unsupported';
    }

    if (Notification.permission === 'denied') {
        return 'denied';
    }

    return Notification.permission === 'granted' &&
        (await currentSubscription()) !== null
        ? 'on'
        : 'off';
}

/**
 * Push per perangkat (PRD-016 NT-1): pasang ke layar utama, aktifkan, kirim uji, dan daftar perangkat.
 */
export function PushDevices({
    settings,
    error,
}: {
    settings: PushSettings;
    error?: string;
}) {
    const [browser, setBrowser] = useState<Browser | null>(null);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const installable = useSyncExternalStore(
        subscribeInstallPrompt,
        canInstall,
        () => false,
    );
    const current = settings.devices.find((device) => device.current);
    const active = browser === 'on' && current !== undefined;

    useEffect(() => {
        let ignore = false;

        void inspectBrowser()
            .catch((): Browser => 'unsupported')
            .then((state) => {
                if (!ignore) {
                    setBrowser(state);
                }
            });

        return () => {
            ignore = true;
        };
    }, [settings.devices]);

    async function enable(publicKey: string) {
        setBusy(true);
        setProblem(null);

        try {
            // Harus langsung dari ketukan pengguna; Safari menolak bila didahului pekerjaan lain.
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                setBrowser(permission === 'denied' ? 'denied' : 'off');
                setBusy(false);

                return;
            }

            const keys = await subscribePush(publicKey);
            router.post('/settings/notifikasi/perangkat', keys, {
                preserveScroll: true,
                onFinish: () => setBusy(false),
            });
        } catch {
            setProblem(
                'Perangkat ini gagal didaftarkan. Periksa koneksi internet, lalu coba lagi.',
            );
            setBusy(false);
        }
    }

    function sendTest() {
        setBusy(true);
        router.post(
            '/settings/notifikasi/perangkat/uji',
            {},
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    return (
        <section
            className="space-y-3 rounded-lg border p-3 text-sm"
            aria-label="Notifikasi di HP dan browser"
        >
            <div>
                <p className="font-medium">HP dan browser</p>
                <p className="text-muted-foreground">
                    Pemberitahuan muncul di layar walau Educore tidak sedang
                    dibuka. Rinciannya baru terlihat setelah masuk.
                </p>
            </div>

            {settings.publicKey === null ? (
                <p className="text-amber-700 dark:text-amber-400">
                    Notifikasi HP belum diatur di server. Pemberitahuan tetap
                    masuk ke ikon lonceng.
                </p>
            ) : (
                <>
                    {browser === null && (
                        <p className="text-muted-foreground">
                            Memeriksa perangkat ini…
                        </p>
                    )}
                    {browser === 'needs-install' && (
                        <div className="space-y-1">
                            <p>
                                Di iPhone dan iPad, pasang Educore ke layar
                                utama dulu (iOS 16.4 ke atas):
                            </p>
                            <ol className="list-decimal space-y-1 pl-5 text-muted-foreground">
                                <li>
                                    Buka Educore di Safari, lalu ketuk tombol
                                    Bagikan.
                                </li>
                                <li>Pilih Tambah ke Layar Utama.</li>
                                <li>
                                    Buka Educore dari ikon barunya, masuk, lalu
                                    kembali ke halaman ini.
                                </li>
                            </ol>
                        </div>
                    )}
                    {browser === 'unsupported' && (
                        <p className="text-amber-700 dark:text-amber-400">
                            Browser ini belum mendukung notifikasi. Pakai
                            Chrome, Edge, Firefox, atau Safari versi terbaru.
                        </p>
                    )}
                    {browser === 'denied' && (
                        <p className="text-amber-700 dark:text-amber-400">
                            Notifikasi diblokir di perangkat ini. Izinkan
                            notifikasi untuk Educore lewat pengaturan situs di
                            browser atau pengaturan aplikasi di HP, lalu muat
                            ulang halaman ini.
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {(browser === 'off' || browser === 'on') && !active && (
                            <Button
                                type="button"
                                size="sm"
                                disabled={busy}
                                onClick={() =>
                                    void enable(settings.publicKey ?? '')
                                }
                            >
                                {busy
                                    ? 'Mengaktifkan…'
                                    : 'Aktifkan notifikasi di perangkat ini'}
                            </Button>
                        )}
                        {active && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={sendTest}
                            >
                                {busy ? 'Mengirim…' : 'Kirim uji'}
                            </Button>
                        )}
                        {installable && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => void promptInstall()}
                            >
                                Pasang Educore di perangkat ini
                            </Button>
                        )}
                    </div>
                    <InputError message={problem ?? error} />
                </>
            )}

            {settings.devices.length > 0 && (
                <ul className="divide-y border-t">
                    {settings.devices.map((device) => (
                        <li
                            key={device.id}
                            className="flex flex-wrap items-center justify-between gap-2 py-2 last:pb-0"
                        >
                            <span>
                                {device.label}
                                {device.current && ' (perangkat ini)'}
                                <span className="block text-xs text-muted-foreground">
                                    Aktif sejak{' '}
                                    {dateFormat.format(new Date(device.since))}
                                </span>
                            </span>
                            <ConfirmAction
                                trigger={
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        aria-label={`Matikan notifikasi di ${device.label}`}
                                    >
                                        Matikan
                                    </Button>
                                }
                                title="Matikan notifikasi?"
                                description={`${device.label} tidak akan menerima pemberitahuan Educore lagi. Pemberitahuan tetap masuk ke ikon lonceng.`}
                                action={`/settings/notifikasi/perangkat/${device.id}/matikan`}
                                confirmLabel="Matikan"
                                destructive
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
