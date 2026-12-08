import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

export type TabOption = { value: string; label: string; badge?: number };

function readParam(param: string): string | null {
    if (typeof window === 'undefined') {
        return null;
    }

    return new URLSearchParams(window.location.search).get(param);
}

/**
 * Tab halaman yang tercatat di alamat (`?tab=`), jadi tetap di tab yang sama setelah muat ulang / kembali
 * (pedoman tampilan UI-1: satu tampilan = satu fungsi utama). Mengganti tab tidak memuat ulang data.
 */
export function usePageTab<T extends string>(
    values: readonly T[],
    fallback: T,
    param = 'tab',
): [T, (value: T) => void] {
    const [tab, setTab] = useState<T>(() => {
        const requested = readParam(param);

        return requested !== null &&
            (values as readonly string[]).includes(requested)
            ? (requested as T)
            : fallback;
    });

    const change = (value: T) => {
        setTab(value);

        try {
            const url = new URL(window.location.href);

            if (value === fallback) {
                url.searchParams.delete(param);
            } else {
                url.searchParams.set(param, value);
            }

            // Simpan state riwayat Inertia apa adanya; hanya alamat yang berubah.
            window.history.replaceState(
                window.history.state,
                '',
                url.toString(),
            );
        } catch {
            // Alamat tidak bisa diubah (mis. pratinjau): tab tetap berganti.
        }
    };

    return [tab, change];
}

const FADE = '48px';

/**
 * Tepi deret yang masih menyimpan tab dibuat memudar. Memakai mask (bukan gradasi warna) supaya cocok di atas
 * latar apa pun: halaman maupun kartu.
 */
function fadeMask(edges: {
    left: boolean;
    right: boolean;
}): React.CSSProperties | undefined {
    if (!edges.left && !edges.right) {
        return undefined;
    }

    const start = edges.left ? `transparent 0, #000 ${FADE}` : '#000 0';
    const end = edges.right
        ? `#000 calc(100% - ${FADE}), transparent 100%`
        : '#000 100%';
    const mask = `linear-gradient(to right, ${start}, ${end})`;

    return { maskImage: mask, WebkitMaskImage: mask };
}

/**
 * Deret tab bergaya *segmented* (UX-8): tab dalam wadah putih membulat, tab aktif berupa "pil" ungu (senada
 * dengan menu samping yang aktif). Bila tab tidak muat (umumnya di HP), deret bisa digeser tanpa batang gulir yang terlihat; tepi yang
 * masih menyimpan tab memudar (+ tombol panah di layar ≥ 640 px), dan tab aktif selalu digeser ke dalam layar.
 * Keyboard: panah kiri/kanan, Home, End.
 */
export function PageTabs<T extends string>({
    tabs,
    value,
    onChange,
    label,
}: {
    tabs: readonly (TabOption & { value: T })[];
    value: T;
    onChange: (value: T) => void;
    label: string;
}) {
    const scrollerRef = useRef<HTMLDivElement>(null);
    const tabRefs = useRef(new Map<string, HTMLButtonElement>());
    const [edges, setEdges] = useState({ left: false, right: false });

    const updateEdges = useCallback(() => {
        const scroller = scrollerRef.current;

        if (!scroller) {
            return;
        }

        const left = scroller.scrollLeft > 4;
        const right =
            scroller.scrollLeft + scroller.clientWidth <
            scroller.scrollWidth - 4;

        setEdges((current) =>
            current.left === left && current.right === right
                ? current
                : { left, right },
        );
    }, []);

    useEffect(() => {
        const scroller = scrollerRef.current;

        if (!scroller) {
            return;
        }

        updateEdges();
        scroller.addEventListener('scroll', updateEdges, { passive: true });

        const observer =
            typeof ResizeObserver === 'undefined'
                ? null
                : new ResizeObserver(updateEdges);
        observer?.observe(scroller);

        return () => {
            scroller.removeEventListener('scroll', updateEdges);
            observer?.disconnect();
        };
    }, [updateEdges, tabs.length]);

    // Tab aktif selalu terlihat: geser deret (bukan halaman) bila tab aktif terpotong di tepi.
    useEffect(() => {
        const scroller = scrollerRef.current;
        const tab = tabRefs.current.get(value);

        if (!scroller || !tab) {
            return;
        }

        const box = scroller.getBoundingClientRect();
        const rect = tab.getBoundingClientRect();
        const margin = 40;

        if (rect.left < box.left + margin) {
            scroller.scrollBy({
                left: rect.left - box.left - margin,
                behavior: 'smooth',
            });
        } else if (rect.right > box.right - margin) {
            scroller.scrollBy({
                left: rect.right - box.right + margin,
                behavior: 'smooth',
            });
        }
    }, [value]);

    const scrollByPage = (direction: -1 | 1) => {
        const scroller = scrollerRef.current;

        scroller?.scrollBy({
            left: direction * scroller.clientWidth * 0.7,
            behavior: 'smooth',
        });
    };

    const onKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
        const index = tabs.findIndex((tab) => tab.value === value);
        let next: number | null = null;

        if (event.key === 'ArrowRight') {
            next = (index + 1) % tabs.length;
        } else if (event.key === 'ArrowLeft') {
            next = (index - 1 + tabs.length) % tabs.length;
        } else if (event.key === 'Home') {
            next = 0;
        } else if (event.key === 'End') {
            next = tabs.length - 1;
        }

        if (next === null) {
            return;
        }

        event.preventDefault();
        onChange(tabs[next].value);
        tabRefs.current.get(tabs[next].value)?.focus();
    };

    const arrowClass =
        'absolute top-1/2 z-10 hidden size-8 -translate-y-1/2 items-center justify-center rounded-full border bg-card text-muted-foreground shadow-sm transition-colors hover:text-foreground sm:flex';

    return (
        <div className="relative -mx-4 sm:mx-0">
            <div
                ref={scrollerRef}
                style={fadeMask(edges)}
                className="[scrollbar-width:none] overflow-x-auto scroll-smooth px-4 sm:px-0 [&::-webkit-scrollbar]:hidden"
            >
                <div
                    role="tablist"
                    aria-label={label}
                    onKeyDown={onKeyDown}
                    className="inline-flex min-w-max items-center gap-1 rounded-xl border bg-card p-1 shadow-xs"
                >
                    {tabs.map((tab) => {
                        const active = tab.value === value;

                        return (
                            <button
                                key={tab.value}
                                ref={(element) => {
                                    if (element) {
                                        tabRefs.current.set(tab.value, element);
                                    } else {
                                        tabRefs.current.delete(tab.value);
                                    }
                                }}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                tabIndex={active ? 0 : -1}
                                onClick={() => onChange(tab.value)}
                                className={cn(
                                    'inline-flex min-h-10 shrink-0 items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium whitespace-nowrap transition-all focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    active
                                        ? 'bg-primary text-primary-foreground shadow-sm'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                            >
                                {tab.label}
                                {tab.badge !== undefined && tab.badge > 0 && (
                                    <span
                                        className={cn(
                                            'min-w-5 rounded-full px-1.5 text-center text-xs leading-5 font-semibold tabular-nums',
                                            active
                                                ? 'bg-primary-foreground/25 text-primary-foreground'
                                                : 'bg-primary/10 text-primary dark:text-accent-foreground',
                                        )}
                                    >
                                        {tab.badge}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>
            </div>

            {/* Tombol panah (≥ 640 px) bila masih ada tab di kiri/kanan. */}
            {edges.left && (
                <button
                    type="button"
                    tabIndex={-1}
                    aria-label="Geser tab ke kiri"
                    onClick={() => scrollByPage(-1)}
                    className={cn(arrowClass, 'left-1')}
                >
                    <ChevronLeft className="size-4" />
                </button>
            )}
            {edges.right && (
                <button
                    type="button"
                    tabIndex={-1}
                    aria-label="Geser tab ke kanan"
                    onClick={() => scrollByPage(1)}
                    className={cn(arrowClass, 'right-1')}
                >
                    <ChevronRight className="size-4" />
                </button>
            )}
        </div>
    );
}
