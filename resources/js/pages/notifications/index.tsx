import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

type Item = {
    id: string;
    title: string;
    body: string;
    read: boolean;
    at: string;
};

const timeFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

/**
 * Kotak notifikasi, dibuka dari ikon lonceng (PRD-016 OD-NT-03).
 */
export default function NotificationIndex({
    items,
    page,
    lastPage,
}: {
    items: Item[];
    page: number;
    lastPage: number;
}) {
    const unread = usePage().props.unreadNotifications ?? 0;
    const [busy, setBusy] = useState(false);

    return (
        <>
            <Head title="Notifikasi" />
            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold">Notifikasi</h1>
                        <p className="text-sm text-muted-foreground">
                            {unread > 0
                                ? `${unread} belum dibaca.`
                                : 'Semua sudah dibaca.'}{' '}
                            Disimpan selama 180 hari.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {unread > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() =>
                                    router.post(
                                        '/notifikasi/baca-semua',
                                        {},
                                        {
                                            preserveScroll: true,
                                            onStart: () => setBusy(true),
                                            onFinish: () => setBusy(false),
                                        },
                                    )
                                }
                            >
                                Tandai semua dibaca
                            </Button>
                        )}
                        <Button variant="outline" asChild>
                            <Link href="/settings/notifikasi">Pengaturan</Link>
                        </Button>
                    </div>
                </div>

                {items.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        Belum ada notifikasi. Kabar yang perlu Anda ketahui atau
                        setujui akan muncul di sini.
                    </p>
                ) : (
                    <ul className="divide-y overflow-hidden rounded-xl border">
                        {items.map((item) => (
                            <li key={item.id}>
                                <Link
                                    href={`/notifikasi/${item.id}/buka`}
                                    className="flex gap-3 p-4 text-sm hover:bg-muted/50"
                                >
                                    <span
                                        aria-hidden
                                        className={`mt-1.5 size-2 shrink-0 rounded-full ${item.read ? 'bg-transparent' : 'bg-primary'}`}
                                    />
                                    <span className="min-w-0 space-y-1">
                                        <span
                                            className={`block break-words ${item.read ? '' : 'font-semibold'}`}
                                        >
                                            {!item.read && (
                                                <span className="sr-only">
                                                    Belum dibaca:{' '}
                                                </span>
                                            )}
                                            {item.title}
                                        </span>
                                        <span className="block break-words whitespace-pre-line text-muted-foreground">
                                            {item.body}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {timeFormat.format(
                                                new Date(item.at),
                                            )}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {lastPage > 1 && (
                    <nav
                        className="flex items-center justify-between gap-2 text-sm"
                        aria-label="Halaman notifikasi"
                    >
                        {page > 1 ? (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`/notifikasi?page=${page - 1}`}>
                                    Lebih baru
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                        <span className="text-muted-foreground">
                            Halaman {page} dari {lastPage}
                        </span>
                        {page < lastPage ? (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`/notifikasi?page=${page + 1}`}>
                                    Lebih lama
                                </Link>
                            </Button>
                        ) : (
                            <span />
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

NotificationIndex.layout = {
    breadcrumbs: [{ title: 'Notifikasi', href: '/notifikasi' }],
};
