import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';

/**
 * Ikon lonceng di kepala halaman (PRD-016 OD-NT-03); angkanya diperbarui tiap pindah halaman.
 */
export function NotificationBell() {
    const unread = usePage().props.unreadNotifications;

    if (unread === null) {
        return null;
    }

    return (
        <Link
            href="/notifikasi"
            aria-label={
                unread > 0 ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi'
            }
            className="relative ml-auto flex size-10 shrink-0 items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <Bell className="size-5" aria-hidden />
            {unread > 0 && (
                <span
                    aria-hidden
                    className="absolute top-0.5 right-0 min-w-4.5 rounded-full bg-red-600 px-1 text-center text-[11px] leading-4.5 font-semibold text-white"
                >
                    {unread > 99 ? '99+' : unread}
                </span>
            )}
        </Link>
    );
}
