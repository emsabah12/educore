import { Form } from '@inertiajs/react';
import { Ban, CreditCard, Nfc } from 'lucide-react';
import { useRef, useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * Kartu presensi pegawai (PRD-001 §22.1, HR-11a). Pembaca kartu USB "keyboard emulation" mengetik nomor chip lalu
 * Enter, jadi formulir langsung terkirim begitu kartu ditempel. Nomor chip tidak ditampilkan (isian tersamar) dan
 * server hanya menyimpan sidik digitalnya + 4 karakter terakhir.
 */

export type AttendanceCard = {
    id: string;
    kind: string;
    kind_label: string;
    hint: string;
    status: 'AKTIF' | 'DICABUT';
    registered_on: string;
    registered_by: string | null;
    revoked_on: string | null;
};

export type CardKindOption = { value: string; label: string };

const dateFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' });

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
}

/** Satu baris kartu: jenis, ••••akhiran, tanggal daftar, tombol Cabut (kartu aktif). */
export function CardRow({
    employeeId,
    card,
    canRevoke,
}: {
    employeeId: string;
    card: AttendanceCard;
    canRevoke: boolean;
}) {
    const active = card.status === 'AKTIF';

    return (
        <li className="flex flex-wrap items-center justify-between gap-2 py-2">
            <div className="flex min-w-0 items-center gap-2">
                <CreditCard className="size-4 shrink-0 text-muted-foreground" />
                <div className="min-w-0 text-sm">
                    <p
                        className={
                            active
                                ? 'font-medium'
                                : 'text-muted-foreground line-through'
                        }
                    >
                        {card.kind_label}{' '}
                        <span className="font-mono">••••{card.hint}</span>
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Didaftarkan {formatDate(card.registered_on)}
                        {card.registered_by
                            ? ` oleh ${card.registered_by}`
                            : ''}
                        {card.revoked_on
                            ? ` · dicabut ${formatDate(card.revoked_on)}`
                            : ''}
                    </p>
                </div>
                {!active && <Badge variant="secondary">Dicabut</Badge>}
            </div>
            {active && canRevoke && (
                <ConfirmAction
                    trigger={
                        <Button type="button" variant="outline" size="sm">
                            <Ban />
                            Cabut
                        </Button>
                    }
                    title={`Cabut ${card.kind_label} ••••${card.hint}?`}
                    description="Kartu ini tidak bisa dipakai absen lagi. Riwayatnya tetap tersimpan; bila keliru, daftarkan ulang kartunya."
                    action={`/pegawai/${employeeId}/kartu-presensi/${card.id}/cabut`}
                    confirmLabel="Cabut kartu"
                    destructive
                    errorBag={`card-revoke-${card.id}`}
                />
            )}
        </li>
    );
}

/** Tombol + pop-up Daftarkan kartu untuk satu pegawai. */
export function RegisterCardButton({
    employeeId,
    employeeName,
    kinds,
    disabledReason,
    size = 'sm',
}: {
    employeeId: string;
    employeeName: string;
    kinds: CardKindOption[];
    /** Bila diisi, tombol nonaktif dengan alasan ini (mis. sudah 2 kartu). */
    disabledReason?: string;
    size?: 'sm' | 'default';
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                type="button"
                variant="outline"
                size={size}
                onClick={() => setOpen(true)}
                disabled={disabledReason !== undefined}
                title={disabledReason}
            >
                <Nfc />
                Daftarkan kartu
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={`Daftarkan kartu — ${employeeName}`}
                description="Pastikan pegawai menyetujui e-KTP-nya dipakai untuk absen. Yang disimpan hanya sidik digital nomor chip, bukan isi KTP."
            >
                <RegisterCardForm
                    employeeId={employeeId}
                    kinds={kinds}
                    onDone={() => setOpen(false)}
                />
            </FormDialog>
        </>
    );
}

function RegisterCardForm({
    employeeId,
    kinds,
    onDone,
}: {
    employeeId: string;
    kinds: CardKindOption[];
    onDone: () => void;
}) {
    const [kind, setKind] = useState(kinds[0]?.value ?? '');
    const uidRef = useRef<HTMLInputElement>(null);

    return (
        <Form
            action={`/pegawai/${employeeId}/kartu-presensi`}
            method="post"
            errorBag={`card-new-${employeeId}`}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            resetOnError={['card_uid']}
            // Kursor kembali ke kotak nomor agar kartu bisa langsung ditempel ulang.
            onError={() => setTimeout(() => uidRef.current?.focus(), 0)}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor={`card-kind-${employeeId}`}>
                            Jenis kartu
                        </Label>
                        <select
                            id={`card-kind-${employeeId}`}
                            name="kind"
                            value={kind}
                            onChange={(event) => setKind(event.target.value)}
                            className={selectClass}
                        >
                            {kinds.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.kind} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor={`card-uid-${employeeId}`}>
                            Tempelkan kartu ke pembaca
                        </Label>
                        <Input
                            id={`card-uid-${employeeId}`}
                            ref={uidRef}
                            name="card_uid"
                            autoFocus
                            autoComplete="off"
                            spellCheck={false}
                            inputMode="none"
                            placeholder="Menunggu kartu…"
                            className="font-mono [-webkit-text-security:disc]"
                            readOnly={processing}
                        />
                        <p className="text-xs text-muted-foreground">
                            Kursor harus berada di kotak ini. Pembaca mengisi
                            nomor dan mengirim formulir otomatis. Gunakan jenis
                            pembaca yang sama dengan kios (13,56 MHz).
                        </p>
                        <InputError message={errors.card_uid} />
                    </div>

                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </>
            )}
        </Form>
    );
}

/** Bagian "Kartu presensi" di detail pegawai. */
export function AttendanceCardsSection({
    employeeId,
    employeeName,
    data,
    isActive,
}: {
    employeeId: string;
    employeeName: string;
    data: { cards: AttendanceCard[]; kinds: CardKindOption[]; max: number };
    isActive: boolean;
}) {
    const active = data.cards.filter((card) => card.status === 'AKTIF');

    return (
        <section className="space-y-3 rounded-xl border p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="font-semibold">Kartu presensi</h2>
                    <p className="text-sm text-muted-foreground">
                        e-KTP atau kartu lain untuk absen di kios (maks.{' '}
                        {data.max} kartu aktif).
                    </p>
                </div>
                {isActive && (
                    <RegisterCardButton
                        employeeId={employeeId}
                        employeeName={employeeName}
                        kinds={data.kinds}
                        disabledReason={
                            active.length >= data.max
                                ? `Sudah ${data.max} kartu aktif. Cabut salah satu dulu.`
                                : undefined
                        }
                    />
                )}
            </div>
            {data.cards.length === 0 ? (
                <p className="rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground">
                    Belum ada kartu terdaftar.
                </p>
            ) : (
                <ul className="divide-y">
                    {data.cards.map((card) => (
                        <CardRow
                            key={card.id}
                            employeeId={employeeId}
                            card={card}
                            canRevoke
                        />
                    ))}
                </ul>
            )}
        </section>
    );
}
