/* Jam pelajaran untuk form & daftar jadwal (PRD-002 §27.3, AC-14b). Aturan yang sama diperiksa lagi di server. */

export type LessonSlot = { no: number; start: string; end: string };

/** Bahan form jadwal metode slot; null di halaman = lembaga memakai jam bebas. */
export type LessonSlotForm = {
    organization_id: string;
    /** Nama paket yang dipakai; null = lembaga belum punya paket jam. */
    set: string | null;
    /** Hari (1 Senin … 7 Ahad) → jam pelajaran; hari tanpa slot tidak ada. */
    days: Record<number, LessonSlot[]>;
};

/** Slot dari `from` sampai sebelum istirahat (jeda) berikutnya: pilihan "Sampai jam ke". */
export function slotsUntilBreak(
    slots: LessonSlot[],
    from: number,
): LessonSlot[] {
    const start = slots.findIndex((slot) => slot.no === from);

    if (start < 0) {
        return [];
    }

    let end = start;

    while (end + 1 < slots.length && slots[end + 1].start === slots[end].end) {
        end++;
    }

    return slots.slice(start, end + 1);
}

/** Jam mulai–selesai yang tepat satu blok slot → nomor slotnya; selain itu null ("Di luar slot"). */
export function matchSlots(
    slots: LessonSlot[],
    start: string,
    end: string,
): { from: number; to: number } | null {
    const first = slots.find((slot) => slot.start === start);
    const last = first
        ? slotsUntilBreak(slots, first.no).find((slot) => slot.end === end)
        : undefined;

    return first && last ? { from: first.no, to: last.no } : null;
}

/** Baris tabel jadwal: satu jam pelajaran, atau jeda sesudah jam ke-`no`. */
export type GridRow = { kind: 'slot' | 'break'; no: number };

export type GridCell<Entry> =
    | { kind: 'entry'; span: number; entry: Entry }
    | { kind: 'empty'; slot: LessonSlot; taken: boolean }
    | { kind: 'break'; start: string; end: string }
    | { kind: 'none' }
    /** Tertutup blok jadwal di atasnya. */
    | { kind: 'covered' };

type TimedEntry = { day: number; start: string; end: string };

/** Baris gabungan semua hari: istirahat ditandai bila minimal satu hari punya jeda sesudah jam itu. */
export function gridRows(days: LessonSlotForm['days']): GridRow[] {
    const lists = Object.values(days);
    const last = Math.max(0, ...lists.map((slots) => slots.length));
    const rows: GridRow[] = [];

    for (let no = 1; no <= last; no++) {
        rows.push({ kind: 'slot', no });

        if (lists.some((slots) => breakAfter(slots, no) !== null)) {
            rows.push({ kind: 'break', no });
        }
    }

    return rows;
}

/** Sel satu hari, sejajar dengan `rows`. Jadwal di luar slot tidak masuk tabel (`entriesOffSlot`). */
export function gridCells<Entry extends TimedEntry>(
    rows: GridRow[],
    slots: LessonSlot[],
    entries: Entry[],
): GridCell<Entry>[] {
    const cells: GridCell<Entry>[] = [];
    const placed = entries.map((entry) => ({
        entry,
        block: matchSlots(slots, entry.start, entry.end),
    }));
    let coveredUntil = -1;

    rows.forEach((row, index) => {
        if (index <= coveredUntil) {
            cells.push({ kind: 'covered' });

            return;
        }

        if (row.kind === 'break') {
            const pause = breakAfter(slots, row.no);
            cells.push(pause ? { kind: 'break', ...pause } : { kind: 'none' });

            return;
        }

        const slot = slots.find((item) => item.no === row.no);
        const match = placed.find((item) => item.block?.from === row.no);

        if (match?.block) {
            const to = match.block.to;
            coveredUntil = rows.findIndex(
                (item) => item.kind === 'slot' && item.no === to,
            );
            cells.push({
                kind: 'entry',
                span: coveredUntil - index + 1,
                entry: match.entry,
            });
        } else if (slot) {
            cells.push({
                kind: 'empty',
                slot,
                taken: entries.some(
                    (entry) => entry.start < slot.end && entry.end > slot.start,
                ),
            });
        } else {
            cells.push({ kind: 'none' });
        }
    });

    return cells;
}

/** Jadwal yang jamnya bukan tepat satu blok slot, termasuk di hari tanpa jam pelajaran. */
export function entriesOffSlot<Entry extends TimedEntry>(
    days: LessonSlotForm['days'],
    entries: Entry[],
): Entry[] {
    return entries.filter(
        (entry) => !matchSlots(days[entry.day] ?? [], entry.start, entry.end),
    );
}

function breakAfter(
    slots: LessonSlot[],
    no: number,
): { start: string; end: string } | null {
    const current = slots.find((slot) => slot.no === no);
    const next = slots.find((slot) => slot.no === no + 1);

    return current && next && current.end !== next.start
        ? { start: current.end, end: next.start }
        : null;
}
