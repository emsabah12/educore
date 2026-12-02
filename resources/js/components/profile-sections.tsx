import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Badge } from '@/components/ui/badge';

/*
 * Bagian dari modul lain di halaman profil orang (PRD-010 DM-8, registri Core ProfileSections): detail siswa,
 * detail pegawai, dan detail anak di portal orang tua. Halaman tidak perlu tahu modul pemiliknya.
 */

export type ProfileSection = {
    key: string;
    title: string;
    items: {
        title: string;
        subtitle: string | null;
        badges: { label: string; tone: 'default' | 'warning' }[];
        rows: { label: string; value: string }[];
        href: string | null;
    }[];
    empty: string | null;
    link: { label: string; href: string } | null;
};

export function ProfileSections({ sections }: { sections: ProfileSection[] }) {
    return (
        <>
            {sections.map((section) => (
                <section
                    key={section.key}
                    className="space-y-3 rounded-xl border p-4"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-base font-semibold">
                            {section.title}
                        </h2>
                        {section.link && (
                            <Link
                                href={section.link.href}
                                className="inline-flex items-center gap-1 text-sm text-primary underline-offset-4 hover:underline"
                            >
                                {section.link.label}
                                <ChevronRight className="size-4" />
                            </Link>
                        )}
                    </div>

                    {section.empty && (
                        <p className="text-sm text-muted-foreground">
                            {section.empty}
                        </p>
                    )}

                    {section.items.length > 0 && (
                        <ul className="divide-y rounded-lg border">
                            {section.items.map((item, index) => {
                                const heading = (
                                    <span className="font-medium">
                                        {item.title}
                                    </span>
                                );

                                return (
                                    <li key={index} className="space-y-2 p-3">
                                        <div className="flex flex-wrap items-center gap-2">
                                            {item.href ? (
                                                <Link
                                                    href={item.href}
                                                    className="underline-offset-4 hover:underline"
                                                >
                                                    {heading}
                                                </Link>
                                            ) : (
                                                heading
                                            )}
                                            {item.badges.map((badge) => (
                                                <Badge
                                                    key={badge.label}
                                                    variant="outline"
                                                    className={
                                                        badge.tone === 'warning'
                                                            ? 'border-amber-500/50 text-amber-800 dark:text-amber-200'
                                                            : undefined
                                                    }
                                                >
                                                    {badge.label}
                                                </Badge>
                                            ))}
                                        </div>
                                        {item.subtitle && (
                                            <p className="text-sm text-muted-foreground">
                                                {item.subtitle}
                                            </p>
                                        )}
                                        <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">
                                            {item.rows.map((row) => (
                                                <div
                                                    key={row.label}
                                                    className="flex gap-2"
                                                >
                                                    <dt className="text-muted-foreground">
                                                        {row.label}
                                                    </dt>
                                                    <dd className="min-w-0 break-words">
                                                        {row.value}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </section>
            ))}
        </>
    );
}
