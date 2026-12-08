import { Link } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * Agenda mendatang ringkas (PRD-002 §24.4, AC-11b): dipakai Dashboard akademik, Kelas saya, dan
 * portal orang tua. Data dari AgendaQuery::upcoming (server sudah menyaring lembaga & penanda portal).
 */
export type UpcomingAgenda = {
    id: string;
    title: string;
    category: string;
    category_label: string;
    start: string;
    end: string;
    description: string | null;
    all_organizations: boolean;
    calendar: string;
    organizations: { id: string; name: string }[];
};

const CATEGORY_CLASS: Record<string, string> = {
    UJIAN: 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-100',
    PRAKTIK:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100',
    KEGIATAN: 'bg-sky-100 text-sky-900 dark:bg-sky-950/60 dark:text-sky-100',
    BATAS_WAKTU:
        'bg-rose-100 text-rose-900 dark:bg-rose-950/60 dark:text-rose-100',
    RAPOR: 'bg-accent text-accent-foreground',
    LAINNYA: 'bg-muted text-foreground',
};

const shortFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

function parse(date: string): Date {
    return new Date(`${date}T00:00:00Z`);
}

function dateText(start: string, end: string): string {
    return start === end
        ? shortFormat.format(parse(start))
        : `${shortFormat.format(parse(start))} – ${shortFormat.format(parse(end))}`;
}

export function AgendaUpcoming({
    title,
    events,
    empty,
    href,
    showScope = true,
    showDescription = false,
}: {
    title: string;
    events: UpcomingAgenda[];
    empty: string;
    /** Tautan "Lihat agenda" (mis. ke Agenda akademik); kosong untuk portal orang tua. */
    href?: string;
    showScope?: boolean;
    showDescription?: boolean;
}) {
    return (
        <section className="space-y-3 rounded-xl border p-5">
            <div className="flex items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-lg font-semibold">
                    <CalendarDays className="size-5 text-primary" />
                    {title}
                </h2>
                {href && (
                    <Link
                        href={href}
                        className="text-sm font-medium text-primary hover:underline"
                    >
                        Lihat agenda
                    </Link>
                )}
            </div>

            {events.length === 0 ? (
                <p className="text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ul className="space-y-2">
                    {events.map((event) => (
                        <li
                            key={event.id}
                            className="flex items-start gap-3 rounded-lg border p-3"
                        >
                            <span className="w-28 shrink-0 font-mono text-xs leading-5 text-muted-foreground">
                                {dateText(event.start, event.end)}
                            </span>
                            <div className="min-w-0 flex-1 space-y-0.5">
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <p className="text-sm font-semibold break-words">
                                        {event.title}
                                    </p>
                                    <span
                                        className={cn(
                                            'rounded-md px-1.5 py-0.5 text-[11px] font-medium',
                                            CATEGORY_CLASS[event.category] ??
                                                CATEGORY_CLASS.LAINNYA,
                                        )}
                                    >
                                        {event.category_label}
                                    </span>
                                </div>
                                {showScope && (
                                    <p className="text-xs text-muted-foreground">
                                        {event.all_organizations
                                            ? `Semua lembaga pemakai ${event.calendar}`
                                            : event.organizations
                                                  .map((item) => item.name)
                                                  .join(', ')}
                                    </p>
                                )}
                                {showDescription && event.description && (
                                    <p className="text-xs break-words text-muted-foreground">
                                        {event.description}
                                    </p>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
