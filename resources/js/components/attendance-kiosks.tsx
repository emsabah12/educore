import { Form, router } from '@inertiajs/react';
import { Ban, KeyRound, MonitorSmartphone } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * Perangkat kios presensi tap kartu (PRD-001 §22.2 HR-11b, PRD-009 KR-3): dipakai halaman Kios presensi pegawai
 * (mode SEKOLAH) dan tab Pengaturan detail asrama (mode ASRAMA). `baseUrl` = alamat aksi per perangkat
 * (`{baseUrl}/{id}/kode-baru`, `{baseUrl}/{id}/cabut`).
 */

export type KioskRow = {
    id: string;
    name: string;
    status: 'AKTIF' | 'DICABUT';
    state: 'TERHUBUNG' | 'MENUNGGU_AKTIVASI' | 'KODE_KEDALUWARSA' | 'DICABUT';
    activated_at: string | null;
    last_seen_at: string | null;
    code_expires_at: string | null;
};

type Activation = { name: string; code: string; expires_at: string };

const dateTime = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function formatDateTime(value: string | null): string {
    return value === null ? '–' : dateTime.format(new Date(value));
}

const stateBadge: Record<
    KioskRow['state'],
    { label: string; className: string }
> = {
    TERHUBUNG: {
        label: 'Terhubung',
        className:
            'border-emerald-500/50 text-emerald-800 dark:text-emerald-200',
    },
    MENUNGGU_AKTIVASI: {
        label: 'Menunggu aktivasi',
        className: 'border-amber-500/50 text-amber-800 dark:text-amber-200',
    },
    KODE_KEDALUWARSA: {
        label: 'Kode kedaluwarsa',
        className: 'border-dashed text-muted-foreground',
    },
    DICABUT: {
        label: 'Dicabut',
        className: 'border-dashed text-muted-foreground',
    },
};

export function KioskSetupSteps({
    kioskUrl,
    codeHours,
}: {
    kioskUrl: string;
    codeHours: number;
}) {
    return (
        <div className="rounded-xl border p-4 text-sm">
            <p className="font-medium">Cara memasang</p>
            <ol className="mt-1 list-decimal space-y-0.5 pl-5 text-muted-foreground">
                <li>
                    Tambah perangkat di sini, catat kode aktivasinya (berlaku{' '}
                    {codeHours} jam).
                </li>
                <li>
                    Di PC/tablet kios, buka{' '}
                    <span className="font-mono break-all text-foreground">
                        {kioskUrl}
                    </span>{' '}
                    lalu masukkan kodenya.
                </li>
                <li>
                    Pasang pembaca kartu USB 13,56 MHz, tekan{' '}
                    <strong>Layar penuh</strong>, dan biarkan halaman terbuka.
                </li>
            </ol>
        </div>
    );
}

export function KioskList({
    kiosks,
    baseUrl,
    emptyText,
}: {
    kiosks: KioskRow[];
    baseUrl: string;
    emptyText: string;
}) {
    if (kiosks.length === 0) {
        return (
            <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                {emptyText}
            </p>
        );
    }

    return (
        <ul className="divide-y rounded-xl border">
            {kiosks.map((kiosk) => (
                <li
                    key={kiosk.id}
                    className="flex flex-wrap items-center justify-between gap-3 p-3"
                >
                    <div className="flex min-w-0 items-start gap-2">
                        <MonitorSmartphone className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                        <div className="min-w-0">
                            <p className="flex flex-wrap items-center gap-2 font-medium">
                                {kiosk.name}
                                <Badge
                                    variant="outline"
                                    className={
                                        stateBadge[kiosk.state].className
                                    }
                                >
                                    {stateBadge[kiosk.state].label}
                                </Badge>
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {kiosk.state === 'MENUNGGU_AKTIVASI'
                                    ? `Kode berlaku s.d. ${formatDateTime(kiosk.code_expires_at)}`
                                    : `Aktif sejak ${formatDateTime(kiosk.activated_at)} · terakhir terlihat ${formatDateTime(kiosk.last_seen_at)}`}
                            </p>
                        </div>
                    </div>
                    {kiosk.status === 'AKTIF' && (
                        <div className="flex flex-wrap gap-2">
                            <ConfirmAction
                                trigger={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                    >
                                        <KeyRound />
                                        Kode baru
                                    </Button>
                                }
                                title={`Buat kode aktivasi baru untuk ${kiosk.name}?`}
                                description="Perangkat yang sedang terhubung akan terputus sampai kode baru dimasukkan di perangkat itu (mis. saat mengganti PC kios)."
                                action={`${baseUrl}/${kiosk.id}/kode-baru`}
                                confirmLabel="Buat kode baru"
                                errorBag={`kiosk-code-${kiosk.id}`}
                            />
                            <ConfirmAction
                                trigger={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                    >
                                        <Ban />
                                        Cabut
                                    </Button>
                                }
                                title={`Cabut perangkat ${kiosk.name}?`}
                                description="Kios ini langsung tidak bisa menerima tap kartu. Presensi yang sudah tercatat tidak berubah."
                                action={`${baseUrl}/${kiosk.id}/cabut`}
                                confirmLabel="Cabut perangkat"
                                destructive
                                errorBag={`kiosk-revoke-${kiosk.id}`}
                            />
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}

export function KioskAddDialog({
    open,
    onOpenChange,
    action,
    description,
    nameMax,
    placeholder,
    hidden = {},
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    action: string;
    description: string;
    nameMax: number;
    placeholder: string;
    hidden?: Record<string, string>;
}) {
    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Tambah perangkat kios"
            description={description}
        >
            <Form
                action={action}
                method="post"
                errorBag="kiosk-new"
                onSuccess={() => onOpenChange(false)}
                resetOnSuccess
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        {Object.entries(hidden).map(([name, value]) => (
                            <input
                                key={name}
                                type="hidden"
                                name={name}
                                value={value}
                            />
                        ))}
                        <div className="grid gap-2">
                            <Label htmlFor="kiosk-name">Nama perangkat</Label>
                            <Input
                                id="kiosk-name"
                                name="name"
                                maxLength={nameMax}
                                placeholder={placeholder}
                                autoFocus
                            />
                            <InputError message={errors.name} />
                        </div>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan & buat kode'}
                        </Button>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}

/** Pop-up kode aktivasi: kode dikirim server sekali lewat flash `kioskActivation` dan tidak disimpan mentah. */
export function KioskActivationDialog({ kioskUrl }: { kioskUrl: string }) {
    const [activation, setActivation] = useState<Activation | null>(null);

    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash
                    ?.kioskActivation as Activation | undefined;

                if (data?.code) {
                    setActivation(data);
                }
            }),
        [],
    );

    return (
        <Dialog
            open={activation !== null}
            onOpenChange={(open) => !open && setActivation(null)}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        Kode aktivasi — {activation?.name}
                    </DialogTitle>
                    <DialogDescription>
                        Masukkan kode ini di PC/tablet kios (
                        <span className="font-mono">{kioskUrl}</span>). Kode
                        hanya tampil sekali, berlaku s.d.{' '}
                        {formatDateTime(activation?.expires_at ?? null)}, dan
                        hanya bisa dipakai satu kali.
                    </DialogDescription>
                </DialogHeader>
                <p className="rounded-xl border bg-muted py-6 text-center font-mono text-4xl font-bold tracking-[0.3em]">
                    {activation?.code}
                </p>
                <DialogFooter>
                    <Button onClick={() => setActivation(null)}>
                        Sudah saya catat
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
