import { HeartPulse } from 'lucide-react';

/** Alergi & riwayat penyakit santri untuk keadaan darurat (PRD-002 §29.3). */
export type HealthNotes = {
    allergies: string | null;
    medical_history: string | null;
};

export function HealthNotesList({ notes }: { notes: HealthNotes }) {
    return (
        <dl className="space-y-1 text-sm">
            {notes.allergies && (
                <div>
                    <dt className="text-xs text-muted-foreground">Alergi</dt>
                    <dd className="break-words whitespace-pre-line">
                        {notes.allergies}
                    </dd>
                </div>
            )}
            {notes.medical_history && (
                <div>
                    <dt className="text-xs text-muted-foreground">
                        Riwayat penyakit
                    </dt>
                    <dd className="break-words whitespace-pre-line">
                        {notes.medical_history}
                    </dd>
                </div>
            )}
        </dl>
    );
}

/** Tertutup lebih dulu, supaya tidak terbaca orang di sekitar saat daftar kamar dibuka. */
export function HealthNotesDetails({ notes }: { notes: HealthNotes }) {
    return (
        <details className="rounded-lg border border-amber-500/50 px-2 py-1.5">
            <summary className="flex cursor-pointer items-center gap-1.5 text-xs font-medium">
                <HeartPulse className="size-4 shrink-0" />
                Ada catatan kesehatan
            </summary>
            <div className="pt-2">
                <HealthNotesList notes={notes} />
            </div>
        </details>
    );
}
