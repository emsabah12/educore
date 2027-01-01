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
