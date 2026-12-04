import { usePage } from '@inertiajs/react';
import { ConfirmAction } from '@/components/confirm-action';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type { GuardianRow } from './guardian-actions';

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

/**
 * Persetujuan notifikasi WhatsApp orang tua/wali dicatat petugas (PRD-010 DM-16, OD-DA-33).
 */
export function GuardianWhatsApp({
    studentId,
    guardian,
}: {
    studentId: string;
    guardian: GuardianRow;
}) {
    const errors = usePage().props.errors as Record<
        string,
        Record<string, string> | string
    >;
    const bag = errors[`whatsapp-${guardian.id}`];
    const error = typeof bag === 'object' ? bag.whatsapp : undefined;
    const on = guardian.whatsapp_since !== null;

    return (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed p-3 text-sm">
            <div>
                <p className="font-medium">Notifikasi WhatsApp</p>
                <p className="text-muted-foreground">
                    {on
                        ? `Bersedia sejak ${dateFormat.format(new Date(guardian.whatsapp_since ?? ''))}`
                        : guardian.phone
                          ? 'Belum ada persetujuan.'
                          : 'Isi nomor HP dulu untuk mencatat persetujuan.'}
                </p>
                <InputError message={error} />
            </div>
            {(on || guardian.phone) && (
                <ConfirmAction
                    trigger={
                        <Button type="button" size="sm" variant="outline">
                            {on ? 'Cabut persetujuan' : 'Catat persetujuan'}
                        </Button>
                    }
                    title={
                        on
                            ? `Cabut persetujuan WhatsApp ${guardian.name}?`
                            : `Catat persetujuan WhatsApp ${guardian.name}?`
                    }
                    description={
                        on
                            ? 'Orang tua/wali ini tidak akan menerima pesan WhatsApp dari aplikasi lagi.'
                            : `Pastikan ${guardian.name} sudah menyatakan bersedia (mis. di formulir pendaftaran). Pesan dikirim ke ${guardian.phone ?? ''}; orang tua bisa berhenti kapan saja dengan membalas BERHENTI.`
                    }
                    action={`/siswa/${studentId}/orang-tua/${guardian.id}/whatsapp`}
                    confirmLabel={on ? 'Cabut' : 'Catat persetujuan'}
                    destructive={on}
                    hidden={{ aktif: on ? '0' : '1' }}
                    errorBag={`whatsapp-${guardian.id}`}
                />
            )}
        </div>
    );
}
