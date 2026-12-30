/**
 * Pemasangan ke layar utama dan push per perangkat (PRD-016 NT-1).
 */

/** Event khusus Chromium; belum ada di tipe bawaan TypeScript. */
type InstallPromptEvent = Event & { prompt: () => Promise<unknown> };

let installEvent: InstallPromptEvent | null = null;
const listeners = new Set<() => void>();

function setInstallEvent(event: InstallPromptEvent | null) {
    installEvent = event;
    listeners.forEach((listener) => listener());
}

/** Dipanggil sekali saat aplikasi dimuat: browser menawarkan pemasangan jauh sebelum halaman Notifikasi dibuka. */
export function watchInstallPrompt() {
    if (typeof window === 'undefined') {
        return;
    }

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        setInstallEvent(event as InstallPromptEvent);
    });
    window.addEventListener('appinstalled', () => setInstallEvent(null));
}

export function subscribeInstallPrompt(listener: () => void) {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

export const canInstall = () => installEvent !== null;

export async function promptInstall() {
    const event = installEvent;
    // Satu event hanya bisa dipakai sekali.
    setInstallEvent(null);
    await event?.prompt();
}

export const isStandalone = () =>
    window.matchMedia('(display-mode: standalone)').matches ||
    ('standalone' in navigator && navigator.standalone === true);

/** iPadOS menyamar sebagai Mac, tetapi punya layar sentuh. */
export const isIos = () =>
    /iPhone|iPad|iPod/.test(navigator.userAgent) ||
    (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1);

export const pushSupported = () =>
    'serviceWorker' in navigator &&
    'PushManager' in window &&
    'Notification' in window;

function toBytes(base64Url: string): Uint8Array<ArrayBuffer> {
    const raw = atob(base64Url.replace(/-/g, '+').replace(/_/g, '/'));
    const bytes = new Uint8Array(raw.length);

    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

function toBase64Url(buffer: ArrayBuffer): string {
    return btoa(String.fromCharCode(...new Uint8Array(buffer)))
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/, '');
}

export type PushKeys = {
    endpoint: string;
    public_key: string;
    auth_token: string;
};

/** Langganan push browser ini, atau null bila belum ada. */
export async function currentSubscription(): Promise<PushSubscription | null> {
    const registration = await navigator.serviceWorker.getRegistration('/');

    return (await registration?.pushManager.getSubscription()) ?? null;
}

/**
 * Daftarkan browser ini ke layanan push. Izin notifikasi harus sudah diberikan.
 */
export async function subscribePush(publicKey: string): Promise<PushKeys> {
    await navigator.serviceWorker.register('/sw.js', { scope: '/' });
    const registration = await navigator.serviceWorker.ready;

    // Langganan lama bisa memakai kunci server yang sudah diganti; mulai dari yang baru.
    await (await registration.pushManager.getSubscription())?.unsubscribe();

    const subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: toBytes(publicKey),
    });
    const key = subscription.getKey('p256dh');
    const auth = subscription.getKey('auth');

    if (key === null || auth === null) {
        throw new Error('Kunci push tidak tersedia.');
    }

    return {
        endpoint: subscription.endpoint,
        public_key: toBase64Url(key),
        auth_token: toBase64Url(auth),
    };
}
