import { Link } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import {
    bottomNavShortcuts,
    homeNavItem,
    useNavGroups,
} from '@/components/app-sidebar';
import { pathOf } from '@/components/nav-main';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types';

const SHORTCUT_COUNT = 3;

/**
 * Menu bawah HP (PRD-000 §13, UX-7): Beranda + 3 pintasan sesuai peran + Menu (membuka menu samping).
 * Pintasan diambil dari daftar prioritas yang memang ada di menu samping pengguna, jadi aturan izinnya sama.
 * Hanya tampil di layar < 768 px.
 */
export function MobileBottomNav() {
    const groups = useNavGroups();
    const { currentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();

    const available = new Set(
        groups.flatMap((group) => group.items.map((item) => pathOf(item.href))),
    );
    const shortcuts = bottomNavShortcuts
        .filter(({ item }) => available.has(pathOf(item.href)))
        .slice(0, SHORTCUT_COUNT);
    const entries: { item: NavItem; label: string }[] = [
        { item: homeNavItem, label: 'Beranda' },
        ...shortcuts,
    ];

    // Hanya satu tombol aktif: alamat paling cocok (aturan sama dengan menu samping).
    let activePath: string | null = null;

    for (const { item } of entries) {
        const path = pathOf(item.href);

        if (
            (currentUrl === path || currentUrl.startsWith(`${path}/`)) &&
            (activePath === null || path.length > activePath.length)
        ) {
            activePath = path;
        }
    }

    const itemClass = (active: boolean) =>
        cn(
            'flex min-h-12 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-lg px-1 py-1.5 text-[11px] font-medium transition-colors',
            active
                ? 'bg-accent text-primary'
                : 'text-muted-foreground hover:text-foreground',
        );

    return (
        <nav
            aria-label="Menu cepat"
            className="fixed inset-x-0 bottom-0 z-40 border-t bg-card/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden"
        >
            <div className="flex h-16 items-stretch gap-1 px-2 py-1.5">
                {entries.map(({ item, label }) => {
                    const active = pathOf(item.href) === activePath;
                    const Icon = item.icon;

                    return (
                        <Link
                            key={pathOf(item.href)}
                            href={item.href}
                            className={itemClass(active)}
                            aria-current={active ? 'page' : undefined}
                        >
                            {Icon && <Icon className="size-5" />}
                            <span className="max-w-full truncate">{label}</span>
                        </Link>
                    );
                })}
                <button
                    type="button"
                    onClick={() => setOpenMobile(true)}
                    className={itemClass(false)}
                >
                    <Menu className="size-5" />
                    <span>Menu</span>
                </button>
            </div>
        </nav>
    );
}
