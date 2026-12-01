import { Keyboard } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/*
 * Pintasan keyboard Kasir (PRD-003 §21.3, UX-4c). Pintasan huruf tidak aktif saat kursor berada di kotak isian
 * atau saat ada pop-up terbuka, supaya tidak mengganggu mengetik. Esc keluar dari kotak isian (pop-up ditutup
 * oleh komponen pop-up sendiri).
 */

export const CASHIER_SHORTCUTS: { keys: string[]; label: string }[] = [
    { keys: ['/'], label: 'Cari siswa' },
    { keys: ['↑', '↓', 'Enter'], label: 'Pilih siswa dari hasil pencarian' },
    { keys: ['B'], label: 'Tagihan & bayar: isi jumlah bayar' },
    { keys: ['S'], label: 'Tab Tabungan' },
    { keys: ['Esc'], label: 'Tutup pop-up / keluar dari kotak isian' },
    { keys: ['?'], label: 'Tampilkan daftar pintasan ini' },
];

function isTyping(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    return (
        target.isContentEditable ||
        ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)
    );
}

function dialogOpen(): boolean {
    return (
        document.querySelector('[role="dialog"], [role="alertdialog"]') !== null
    );
}

/**
 * Daftarkan pintasan satu huruf/tanda. Dipanggil hanya bila tombol ditekan tanpa Ctrl/Alt/⌘, bukan saat mengetik,
 * dan tidak ada pop-up terbuka.
 */
export function useShortcuts(handlers: Record<string, () => void>): void {
    useEffect(() => {
        const listener = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                if (isTyping(event.target) && !dialogOpen()) {
                    (event.target as HTMLElement).blur();
                }

                return;
            }

            if (
                event.ctrlKey ||
                event.metaKey ||
                event.altKey ||
                event.repeat ||
                isTyping(event.target) ||
                dialogOpen()
            ) {
                return;
            }

            const handler =
                handlers[event.key.toLowerCase()] ?? handlers[event.key];

            if (handler) {
                event.preventDefault();
                handler();
            }
        };

        window.addEventListener('keydown', listener);

        return () => window.removeEventListener('keydown', listener);
    }, [handlers]);
}

/** Fokuskan elemen dengan id sesudah tampilan diperbarui (mis. sesudah pindah tab). */
export function focusById(id: string, select = false): void {
    window.setTimeout(() => {
        const element = document.getElementById(id);

        if (element instanceof HTMLInputElement) {
            element.focus();

            if (select) {
                element.select();
            }
        } else {
            element?.focus();
        }
    }, 0);
}

/** Tombol "Pintasan" + pop-up daftar pintasan; juga dibuka dengan "?". */
export function CashierShortcutsHelp() {
    const [open, setOpen] = useState(false);

    useShortcuts(useStableHandlers({ '?': () => setOpen(true) }));

    return (
        <>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => setOpen(true)}
                className="hidden sm:inline-flex"
            >
                <Keyboard />
                Pintasan
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Pintasan keyboard Kasir</DialogTitle>
                        <DialogDescription>
                            Huruf pintasan tidak aktif saat kursor ada di kotak
                            isian. Tekan Esc dulu untuk keluar dari kotak isian.
                        </DialogDescription>
                    </DialogHeader>
                    <ul className="divide-y text-sm">
                        {CASHIER_SHORTCUTS.map((shortcut) => (
                            <li
                                key={shortcut.label}
                                className="flex items-center justify-between gap-4 py-2"
                            >
                                <span>{shortcut.label}</span>
                                <span className="flex shrink-0 gap-1">
                                    {shortcut.keys.map((key) => (
                                        <kbd
                                            key={key}
                                            className="rounded border bg-muted px-1.5 py-0.5 font-mono text-xs"
                                        >
                                            {key}
                                        </kbd>
                                    ))}
                                </span>
                            </li>
                        ))}
                    </ul>
                </DialogContent>
            </Dialog>
        </>
    );
}

/** Objek handler yang tidak berganti tiap render (agar listener tidak dipasang ulang terus). */
export function useStableHandlers(
    handlers: Record<string, () => void>,
): Record<string, () => void> {
    const [stable] = useState(() => ({}) as Record<string, () => void>);
    Object.assign(stable, handlers);

    return stable;
}
