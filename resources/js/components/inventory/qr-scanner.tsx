import { CheckCircle2, LoaderCircle, TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

export type ScanOutcome = { ok: boolean; message: string };

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    /** Dipanggil sekali per QR terbaca; hasilnya tampil di bawah kamera. */
    onCode: (text: string) => Promise<ScanOutcome>;
};

/** Jeda sebelum QR yang sama boleh diproses lagi (agar satu label tidak terkirim berulang). */
const SAME_CODE_PAUSE_MS = 2500;
/** Jarak antar-pemeriksaan gambar kamera; cukup cepat untuk HP murah tanpa menghabiskan baterai. */
const SCAN_INTERVAL_MS = 250;

function cameraError(error: unknown): string {
    const name = error instanceof DOMException ? error.name : '';

    if (name === 'NotAllowedError' || name === 'SecurityError') {
        return 'Izin kamera ditolak. Izinkan kamera untuk situs ini di pengaturan peramban, lalu buka lagi.';
    }

    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
        return 'Kamera tidak ditemukan di perangkat ini.';
    }

    if (name === 'NotReadableError') {
        return 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi itu lalu coba lagi.';
    }

    return 'Kamera tidak bisa dibuka. Gunakan kolom cari sebagai gantinya.';
}

/**
 * Pemindai QR label aset dengan kamera belakang (PRD-013 §12.4, OD-IV-40). Pustaka jsQR baru dimuat saat pemindai
 * dibuka, jadi halaman lain tidak ikut berat. Kamera tetap menyala sampai ditutup agar petugas bisa memindai barang
 * satu per satu tanpa membuka ulang. Gambar kamera tidak dikirim ke mana pun; hanya isi QR yang terbaca.
 */
export function QrScanner({ open, onOpenChange, title, onCode }: Props) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const onCodeRef = useRef(onCode);
    const [status, setStatus] = useState<'starting' | 'scanning' | 'error'>(
        'starting',
    );
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [last, setLast] = useState<ScanOutcome | null>(null);

    useEffect(() => {
        onCodeRef.current = onCode;
    }, [onCode]);

    useEffect(() => {
        if (!open) {
            return;
        }

        let stopped = false;
        let stream: MediaStream | null = null;
        let timer: number | undefined;
        let processing = false;
        let lastText = '';
        let lastAt = 0;

        setStatus('starting');
        setError('');
        setLast(null);

        const fail = (message: string) => {
            if (!stopped) {
                setStatus('error');
                setError(message);
            }
        };

        const start = async () => {
            if (
                !window.isSecureContext ||
                !navigator.mediaDevices?.getUserMedia
            ) {
                fail(
                    'Kamera hanya bisa dipakai di alamat https. Gunakan kolom cari sebagai gantinya.',
                );

                return;
            }

            try {
                const [{ default: jsQR }, media] = await Promise.all([
                    import('jsqr'),
                    navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: 'environment' } },
                        audio: false,
                    }),
                ]);
                stream = media;

                if (stopped) {
                    media.getTracks().forEach((track) => track.stop());

                    return;
                }

                const video = videoRef.current;

                if (!video) {
                    return;
                }

                video.srcObject = media;
                await video.play();
                setStatus('scanning');

                const canvas = document.createElement('canvas');
                const context = canvas.getContext('2d', {
                    willReadFrequently: true,
                });

                const tick = async () => {
                    if (stopped) {
                        return;
                    }

                    if (
                        !processing &&
                        context &&
                        video.readyState >= video.HAVE_ENOUGH_DATA &&
                        video.videoWidth > 0
                    ) {
                        // Diperkecil dulu: jsQR cukup dengan ~640 px dan jauh lebih cepat.
                        const scale = Math.min(1, 640 / video.videoWidth);
                        canvas.width = Math.round(video.videoWidth * scale);
                        canvas.height = Math.round(video.videoHeight * scale);
                        context.drawImage(
                            video,
                            0,
                            0,
                            canvas.width,
                            canvas.height,
                        );
                        const image = context.getImageData(
                            0,
                            0,
                            canvas.width,
                            canvas.height,
                        );
                        const code = jsQR(
                            image.data,
                            image.width,
                            image.height,
                            {
                                inversionAttempts: 'dontInvert',
                            },
                        );
                        const text = code?.data.trim() ?? '';
                        const now = Date.now();

                        if (
                            text !== '' &&
                            !(
                                text === lastText &&
                                now - lastAt < SAME_CODE_PAUSE_MS
                            )
                        ) {
                            processing = true;
                            setBusy(true);
                            lastText = text;
                            lastAt = now;

                            try {
                                const outcome = await onCodeRef.current(text);

                                if (!stopped) {
                                    setLast(outcome);
                                    navigator.vibrate?.(
                                        outcome.ok ? 60 : [40, 60, 40],
                                    );
                                }
                            } finally {
                                processing = false;
                                lastAt = Date.now();

                                if (!stopped) {
                                    setBusy(false);
                                }
                            }
                        }
                    }

                    timer = window.setTimeout(
                        () => void tick(),
                        SCAN_INTERVAL_MS,
                    );
                };

                void tick();
            } catch (caught) {
                fail(cameraError(caught));
            }
        };

        void start();

        return () => {
            stopped = true;
            window.clearTimeout(timer);
            stream?.getTracks().forEach((track) => track.stop());
        };
    }, [open]);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[95dvh] overflow-y-auto p-4 sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="pr-8 break-words">
                        {title}
                    </DialogTitle>
                    <DialogDescription>
                        Arahkan kamera ke QR label aset. Barang langsung
                        tercatat; pindai label berikutnya tanpa menutup.
                    </DialogDescription>
                </DialogHeader>

                <div className="relative aspect-square w-full overflow-hidden rounded-lg bg-black">
                    <video
                        ref={videoRef}
                        className="h-full w-full object-cover"
                        playsInline
                        muted
                        aria-label="Gambar kamera"
                    />
                    {status === 'scanning' && (
                        <div
                            aria-hidden
                            className="pointer-events-none absolute inset-[18%] rounded-xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.35)]"
                        />
                    )}
                    {status === 'starting' && (
                        <div className="absolute inset-0 flex items-center justify-center gap-2 text-sm text-white">
                            <LoaderCircle className="size-4 animate-spin" />
                            Membuka kamera…
                        </div>
                    )}
                    {status === 'error' && (
                        <div className="absolute inset-0 flex items-center justify-center p-6 text-center text-sm text-white">
                            {error}
                        </div>
                    )}
                    {busy && (
                        <div className="absolute inset-x-0 bottom-0 flex items-center justify-center gap-2 bg-black/60 py-2 text-xs text-white">
                            <LoaderCircle className="size-3.5 animate-spin" />
                            Menyimpan…
                        </div>
                    )}
                </div>

                <div
                    aria-live="polite"
                    className={cn(
                        'flex min-h-12 items-start gap-2 rounded-lg border p-3 text-sm break-words',
                        last?.ok &&
                            'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200',
                        last &&
                            !last.ok &&
                            'border-destructive/40 bg-destructive/5 text-destructive',
                    )}
                >
                    {last ? (
                        <>
                            {last.ok ? (
                                <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                            ) : (
                                <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                            )}
                            <span className="min-w-0">{last.message}</span>
                        </>
                    ) : (
                        <span className="text-muted-foreground">
                            Belum ada QR yang terbaca.
                        </span>
                    )}
                </div>

                <Button
                    type="button"
                    variant="outline"
                    onClick={() => onOpenChange(false)}
                >
                    Selesai memindai
                </Button>
            </DialogContent>
        </Dialog>
    );
}
