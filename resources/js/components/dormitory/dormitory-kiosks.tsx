import { Plus } from 'lucide-react';
import { useState } from 'react';
import type { KioskRow } from '@/components/attendance-kiosks';
import {
    KioskActivationDialog,
    KioskAddDialog,
    KioskList,
    KioskSetupSteps,
} from '@/components/attendance-kiosks';
import { Button } from '@/components/ui/button';

export type DormitoryKiosks = {
    rows: KioskRow[];
    kioskUrl: string;
    nameMax: number;
    codeHours: number;
};

/**
 * Kios presensi asrama di tab Pengaturan detail asrama (PRD-009 KR-3): santri dan pengawas asrama ini menempelkan kartu
 * pada jam buka jenis absen.
 */
export function DormitoryKioskSettings({
    dormitoryId,
    dormitoryName,
    data,
}: {
    dormitoryId: string;
    dormitoryName: string;
    data: DormitoryKiosks;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <section className="space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="font-semibold">Kios presensi</h2>
                    <p className="text-xs text-muted-foreground">
                        Santri dan pengawas menempelkan kartu di kios ini pada
                        jam buka jenis absen. Tap di luar jam buka ditolak.
                    </p>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => setAdding(true)}
                >
                    <Plus />
                    Tambah perangkat
                </Button>
            </div>

            <KioskSetupSteps
                kioskUrl={data.kioskUrl}
                codeHours={data.codeHours}
            />

            <KioskList
                kiosks={data.rows}
                baseUrl="/asrama/kios"
                emptyText="Belum ada perangkat kios di asrama ini."
            />

            <KioskAddDialog
                open={adding}
                onOpenChange={setAdding}
                action={`/asrama/${dormitoryId}/kios`}
                description={`Untuk ${dormitoryName}. Hanya penghuni asrama ini yang bisa absen di kios ini.`}
                nameMax={data.nameMax}
                placeholder="mis. Pintu asrama putra"
            />

            <KioskActivationDialog kioskUrl={data.kioskUrl} />
        </section>
    );
}
