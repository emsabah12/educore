import { Head } from '@inertiajs/react';
import { Maximize, Nfc } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

/*
 * Layar kios presensi tap kartu (PRD-001 §22.2, HR-11b). Pembaca kartu USB "keyboard emulation" mengetik nomor chip
 * lalu Enter ke kotak isian tersembunyi yang selalu difokuskan. Hasil (MASUK/PULANG/…) tampil ±4 detik dengan bunyi.
 * Jam tampil mengikuti jam server (selisih dihitung saat halaman dimuat); jam yang tercatat tetap jam server.
 */

type TapResult = {
    result:
        | 'MASUK'
        | 'PULANG'
        | 'DIABAIKAN'
        | 'TIDAK_DIKENAL'
        | 'DITOLAK'
        | 'GANGGUAN';
    name: string | null;
    time: string | null;
    late: number;
    early: number;
    message: string | null;
};

type Props = {
    kiosk: { name: string; organization: string };
    serverTime: string;
    /** Zona waktu yayasan (EDUCORE_TIMEZONE), agar jam di layar sama dengan jam yang tercatat. */
    timezone: string;
};

const SHOW_MS = 4000;

const tone: Record<TapResult['result'], string> = {
    MASUK: 'bg-emerald-600',
    PULANG: 'bg-sky-600',
    DIABAIKAN: 'bg-amber-500 text-slate-950',
    TIDAK_DIKENAL: 'bg-red-600',
    DITOLAK: 'bg-red-600',
    GANGGUAN: 'bg-red-600',
};

/** Bunyi pendek: dua nada naik = berhasil, satu nada rendah = gagal. Diam saja bila browser menolak. */
function beep(ok: boolean): void {
    try {
        const context = new AudioContext();
        const notes = ok ? [880, 1320] : [220];

        notes.forEach((frequency, index) => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            oscillator.frequency.value = frequency;
            gain.gain.value = 0.15;
            oscillator.connect(gain).connect(context.destination);
            const start = context.currentTime + index * 0.15;
            oscillator.start(start);
            oscillator.stop(start + (ok ? 0.12 : 0.4));
        });

        setTimeout(() => void context.close(), 1000);
    } catch {
        // Tanpa bunyi tetap berfungsi.
    }
}

export default function KioskAttendance({
    kiosk,
    serverTime,
    timezone,
}: Props) {
    const [timeFormat] = useState(
        () =>
            new Intl.DateTimeFormat('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
                timeZone: timezone,
            }),
    );
    const [dateFormat] = useState(
        () =>
            new Intl.DateTimeFormat('id-ID', {
                dateStyle: 'full',
                timeZone: timezone,
            }),
    );
    const offset = useRef(new Date(serverTime).getTime() - Date.now());
    const [now, setNow] = useState(() => new Date(Date.now() + offset.current));
    const [shown, setShown] = useState<TapResult | null>(null);
    const [busy, setBusy] = useState(false);
    const [ready, setReady] = useState(true);
    const input = useRef<HTMLInputElement>(null);
    const hideTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const focus = useCallback(() => input.current?.focus(), []);

    useEffect(() => {
        const tick = setInterval(
            () => setNow(new Date(Date.now() + offset.current)),
            1000,
        );
        // Kotak isian harus selalu fokus agar ketikan pembaca kartu masuk.
        const keepFocus = setInterval(() => {
            if (document.activeElement !== input.current) {
                focus();
            }

            setReady(document.activeElement === input.current);
        }, 1000);
        // Muat ulang tiap 6 jam agar halaman & jam tetap segar di kios yang menyala berhari-hari.
        const refresh = setTimeout(
            () => window.location.reload(),
            6 * 60 * 60 * 1000,
        );

        return () => {
            clearInterval(tick);
            clearInterval(keepFocus);
            clearTimeout(refresh);
        };
    }, [focus]);

    const show = (result: TapResult) => {
        setShown(result);
        beep(result.result === 'MASUK' || result.result === 'PULANG');

        if (hideTimer.current) {
            clearTimeout(hideTimer.current);
        }

        hideTimer.current = setTimeout(() => setShown(null), SHOW_MS);
    };

    const submit = async (uid: string) => {
        if (busy || uid.trim() === '') {
            return;
        }

        setBusy(true);

        try {
            const response = await fetch('/kios-presensi/tap', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ uid }),
            });

            if (response.status === 401) {
                window.location.reload();

                return;
            }

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            show((await response.json()) as TapResult);
        } catch {
            show({
                result: 'GANGGUAN',
                name: null,
                time: null,
                late: 0,
                early: 0,
                message:
                    'Tidak terhubung ke server. Periksa internet lalu tempelkan kartu lagi.',
            });
        } finally {
            setBusy(false);
            focus();
        }
    };

    const title: Record<TapResult['result'], string> = {
        MASUK: 'MASUK',
        PULANG: 'PULANG',
        DIABAIKAN: 'Sudah tercatat',
        TIDAK_DIKENAL: 'Kartu tidak dikenal',
        DITOLAK: 'Tidak bisa absen',
        GANGGUAN: 'Gangguan jaringan',
    };

    return (
        <>
            <Head title={`Kios presensi — ${kiosk.name}`} />

            <div
                className="relative flex min-h-svh flex-col items-center justify-between gap-6 p-6 text-center select-none"
                onClick={focus}
            >
                <input
                    ref={input}
                    aria-label="Nomor kartu dari pembaca"
                    autoFocus
                    autoComplete="off"
                    inputMode="none"
                    className="absolute h-px w-px opacity-0"
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            const value = event.currentTarget.value;
                            event.currentTarget.value = '';
                            void submit(value);
                        }
                    }}
                />

                <header className="flex w-full items-start justify-between gap-4">
                    <div className="text-left">
                        <p className="text-lg font-semibold">
                            {kiosk.organization}
                        </p>
                        <p className="text-sm text-slate-400">{kiosk.name}</p>
                    </div>
                    <button
                        type="button"
                        onClick={(event) => {
                            event.stopPropagation();
                            void document.documentElement
                                .requestFullscreen?.()
                                .catch(() => undefined);
                            focus();
                        }}
                        className="inline-flex items-center gap-2 rounded-md border border-slate-700 px-3 py-2 text-sm text-slate-300 hover:bg-slate-800"
                    >
                        <Maximize className="size-4" />
                        Layar penuh
                    </button>
                </header>

                <main className="flex w-full max-w-3xl flex-1 flex-col items-center justify-center gap-6">
                    {shown ? (
                        <div
                            role="status"
                            className={`w-full rounded-3xl p-10 shadow-2xl ${tone[shown.result]}`}
                        >
                            <p className="text-5xl font-black tracking-wide sm:text-6xl">
                                {title[shown.result]}
                                {shown.time &&
                                (shown.result === 'MASUK' ||
                                    shown.result === 'PULANG')
                                    ? ` ${shown.time}`
                                    : ''}
                            </p>
                            {shown.name && (
                                <p className="mt-4 text-3xl font-semibold">
                                    {shown.name}
                                </p>
                            )}
                            {shown.late > 0 && (
                                <p className="mt-3 text-xl">
                                    Terlambat {shown.late} menit
                                </p>
                            )}
                            {shown.early > 0 && (
                                <p className="mt-3 text-xl">
                                    Pulang cepat {shown.early} menit
                                </p>
                            )}
                            {shown.message && (
                                <p className="mt-3 text-xl">{shown.message}</p>
                            )}
                        </div>
                    ) : (
                        <>
                            <p className="font-mono text-7xl font-bold tabular-nums sm:text-8xl">
                                {timeFormat.format(now).replaceAll(':', '.')}
                            </p>
                            <p className="text-xl text-slate-300">
                                {dateFormat.format(now)}
                            </p>
                            <div className="mt-6 flex flex-col items-center gap-3 rounded-3xl border border-slate-700 px-10 py-8">
                                <Nfc
                                    className={`size-16 ${busy ? 'animate-pulse text-sky-400' : 'text-slate-200'}`}
                                />
                                <p className="text-3xl font-semibold">
                                    {busy ? 'Memproses…' : 'Tempelkan kartu'}
                                </p>
                                <p className="text-slate-400">
                                    e-KTP atau kartu presensi Anda
                                </p>
                            </div>
                        </>
                    )}
                </main>

                <footer className="text-sm text-slate-500">
                    {ready
                        ? 'Pembaca kartu siap.'
                        : 'Klik layar sekali agar pembaca kartu siap.'}
                </footer>
            </div>
        </>
    );
}
