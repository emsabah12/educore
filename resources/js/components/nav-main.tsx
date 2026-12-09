import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

export function pathOf(href: NavItem['href']): string {
    const url = toUrl(href);

    try {
        return new URL(url, 'http://localhost').pathname;
    } catch {
        return url;
    }
}

/**
 * Menu samping berkelompok (pedoman tampilan UI-1) dengan **buka-tutup otomatis** (UX-8): hanya satu kelompok
 * terbuka; bawaannya kelompok yang memuat halaman aktif. Membuka kelompok lain menutup yang sebelumnya; pindah
 * ke halaman di kelompok lain otomatis membuka kelompok itu. Hanya satu menu yang ditandai aktif: yang alamatnya
 * paling cocok dengan halaman sekarang (mis. /pegawai/123 → "Pegawai").
 */
export function NavMain({ groups }: { groups: NavGroup[] }) {
    const { currentUrl } = useCurrentUrl();
    const { state, isMobile } = useSidebar();

    let activeHref: string | null = null;

    for (const group of groups) {
        for (const item of group.items) {
            const path = pathOf(item.href);
            const matches =
                currentUrl === path || currentUrl.startsWith(`${path}/`);

            if (
                matches &&
                (activeHref === null || path.length > activeHref.length)
            ) {
                activeHref = path;
            }
        }
    }

    const activeKey =
        groups.find(
            (group) =>
                group.title &&
                group.items.some((item) => pathOf(item.href) === activeHref),
        )?.key ?? null;
    const [openKey, setOpenKey] = useState<string | null>(activeKey);
    const [seenActiveKey, setSeenActiveKey] = useState<string | null>(
        activeKey,
    );

    // Pindah ke halaman di kelompok lain → kelompok itu terbuka, yang lain menutup.
    if (activeKey !== seenActiveKey) {
        setSeenActiveKey(activeKey);

        if (activeKey !== null) {
            setOpenKey(activeKey);
        }
    }

    // Sidebar diciutkan jadi ikon: tampilkan semua ikon tanpa judul kelompok.
    const iconOnly = state === 'collapsed' && !isMobile;
    const anchorRef = useRef<HTMLSpanElement>(null);

    // Menu panjang dan bisa digulir (mode lengkap maupun ikon): bila menu halaman aktif berada di luar
    // layar, geser isi menu samping (bukan halaman) supaya menu aktif tampil di tengah.
    useEffect(() => {
        // Tunggu animasi buka kelompok selesai, baru posisi menu aktif bisa dihitung.
        const timer = window.setTimeout(() => {
            const content = anchorRef.current?.closest<HTMLElement>(
                '[data-sidebar="content"]',
            );
            const active = content?.querySelector<HTMLElement>(
                '[data-sidebar="menu-button"][data-active="true"]',
            );

            if (!content || !active) {
                return;
            }

            const box = content.getBoundingClientRect();
            const rect = active.getBoundingClientRect();

            if (rect.top < box.top || rect.bottom > box.bottom) {
                content.scrollTop +=
                    rect.top - box.top - (box.height - rect.height) / 2;
            }
        }, 300);

        return () => window.clearTimeout(timer);
    }, [iconOnly, activeHref]);

    return (
        <>
            <span ref={anchorRef} hidden />
            {groups.map((group) => {
                const hasActive = group.key === activeKey;
                const open = iconOnly || !group.title || openKey === group.key;
                const menu = (
                    <SidebarMenu>
                        {group.items.map((item) => (
                            <SidebarMenuItem key={`${group.key}-${item.title}`}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={pathOf(item.href) === activeHref}
                                    tooltip={{ children: item.title }}
                                >
                                    <Link href={item.href}>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                );

                if (!group.title) {
                    return (
                        <SidebarGroup key={group.key} className="px-2 py-0">
                            {menu}
                        </SidebarGroup>
                    );
                }

                return (
                    <Collapsible
                        key={group.key}
                        open={open}
                        onOpenChange={(value) =>
                            setOpenKey(value ? group.key : null)
                        }
                        className="group/collapsible"
                    >
                        {/* Mode ikon: garis tipis pemisah antarkelompok sebagai pengganti judul. */}
                        <SidebarGroup className="px-2 py-0 group-data-[collapsible=icon]:mt-1 group-data-[collapsible=icon]:border-t group-data-[collapsible=icon]:border-sidebar-border group-data-[collapsible=icon]:pt-1">
                            <SidebarGroupLabel asChild>
                                <CollapsibleTrigger className="flex w-full items-center justify-between gap-2">
                                    <span className="flex items-center gap-1.5">
                                        {group.title}
                                        {/* Penanda kelompok halaman aktif saat tertutup. */}
                                        {hasActive && !open && (
                                            <span
                                                aria-hidden
                                                className="size-1.5 rounded-full bg-primary"
                                            />
                                        )}
                                    </span>
                                    <span className="flex items-center gap-1.5">
                                        {!open && (
                                            <span className="rounded-full bg-sidebar-accent px-1.5 text-[10px] font-medium text-sidebar-foreground/70 tabular-nums">
                                                {group.items.length}
                                            </span>
                                        )}
                                        <ChevronRight className="size-4 transition-transform group-data-[state=open]/collapsible:rotate-90" />
                                    </span>
                                </CollapsibleTrigger>
                            </SidebarGroupLabel>
                            <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down">
                                <SidebarGroupContent>
                                    {menu}
                                </SidebarGroupContent>
                            </CollapsibleContent>
                        </SidebarGroup>
                    </Collapsible>
                );
            })}
        </>
    );
}
