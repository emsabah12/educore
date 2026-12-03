import { Form } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import type { ScheduleRow } from '@/components/dormitory/visit-forms';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * Jadwal kunjungan asrama di tab Pengaturan detail asrama (PRD-010 DM-10, OD-DA-11): opsional; tanpa jadwal =
 * kunjungan kapan saja. Di luar jadwal kunjungan tetap bisa dicatat, bertanda.
 */
export function VisitScheduleSettings({
    dormitoryId,
    rows,
    days,
    canManage,
}: {
    dormitoryId: string;
    rows: ScheduleRow[];
    days: { value: string; label: string }[];
    canManage: boolean;
}) {
    const [adding, setAdding] = useState(false);
    const base = `/asrama/${dormitoryId}/jadwal-kunjungan`;

    return (
        <section className="space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="font-semibold">Jadwal kunjungan</h2>
                    <p className="text-xs text-muted-foreground">
                        Opsional. Tanpa jadwal, kunjungan bisa dicatat kapan
                        saja. Kunjungan di luar jadwal tetap bisa dicatat dan
                        diberi tanda “Di luar jadwal”.
                    </p>
                </div>
                {canManage && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setAdding(true)}
                    >
                        <Plus />
                        Tambah jadwal
                    </Button>
                )}
            </div>

            {rows.length === 0 ? (
                <p className="text-muted-foreground">
                    Belum ada jadwal: kunjungan kapan saja.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {rows.map((row) => (
                        <li
                            key={row.id}
                            className="flex items-center justify-between gap-2 px-3 py-2"
                        >
                            <span>
                                <span className="font-medium">{row.day}</span>{' '}
                                {row.start.replace(':', '.')}–
                                {row.end.replace(':', '.')}
                            </span>
                            {canManage && (
                                <ConfirmAction
                                    trigger={
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            aria-label={`Hapus jadwal ${row.label}`}
                                        >
                                            <Trash2 />
                                        </Button>
                                    }
                                    title={`Hapus jadwal ${row.label}?`}
                                    description="Kunjungan yang sudah tercatat tidak berubah."
                                    action={`${base}/${row.id}`}
                                    method="delete"
                                    confirmLabel="Hapus jadwal"
                                    destructive
                                    errorBag={`visit-schedule-${row.id}`}
                                />
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {canManage && (
                <FormDialog
                    open={adding}
                    onOpenChange={setAdding}
                    title="Tambah jadwal kunjungan"
                    description="Jam menurut waktu setempat yayasan."
                >
                    <Form
                        action={base}
                        method="post"
                        errorBag="visit-schedule-new"
                        resetOnSuccess
                        onSuccess={() => setAdding(false)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="schedule-day">Hari</Label>
                                    <select
                                        id="schedule-day"
                                        name="weekday"
                                        className={selectClass}
                                        defaultValue="7"
                                    >
                                        {days.map((day) => (
                                            <option
                                                key={day.value}
                                                value={day.value}
                                            >
                                                {day.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.weekday} />
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="grid gap-2">
                                        <Label htmlFor="schedule-start">
                                            Jam mulai
                                        </Label>
                                        <Input
                                            id="schedule-start"
                                            name="start"
                                            type="time"
                                            defaultValue="08:00"
                                            required
                                        />
                                        <InputError message={errors.start} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="schedule-end">
                                            Jam selesai
                                        </Label>
                                        <Input
                                            id="schedule-end"
                                            name="end"
                                            type="time"
                                            defaultValue="12:00"
                                            required
                                        />
                                        <InputError message={errors.end} />
                                    </div>
                                </div>
                                <InputError message={errors.form} />
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Menyimpan…'
                                        : 'Simpan jadwal'}
                                </Button>
                            </>
                        )}
                    </Form>
                </FormDialog>
            )}
        </section>
    );
}
