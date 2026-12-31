import { Form } from '@inertiajs/react';
import { BadgeCheck, Undo2 } from 'lucide-react';
import { useState } from 'react';
import {
    differenceText,
    formatNumber,
    formatRupiah,
} from '@/components/finance/cashier-session-parts';
import type { SessionDetail } from '@/components/finance/cashier-session-parts';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Pemeriksaan bendahara (PRD-017 §4 butir 5, TK-2): hitung uang yang diserahkan, lalu tandai diperiksa atau kembalikan. */
export function VerifySession({
    session,
    base,
    noteMax,
}: {
    session: SessionDetail;
    base: string;
    noteMax: number;
}) {
    const [returning, setReturning] = useState(false);
    const [amount, setAmount] = useState('');
    const digits = amount.replace(/\D/g, '');
    const received = digits === '' ? null : Number(digits);
    const expected = session.current_expected ?? 0;
    const counted = session.counted_amount ?? 0;
    const correction = expected - (session.expected_amount ?? 0);
    const agrees =
        received === null ||
        received === counted ||
        received === counted + correction;
    const difference = received === null ? null : received - expected;

    return (
        <section
            aria-labelledby="verify-title"
            className="space-y-4 rounded-xl border p-4 sm:max-w-xl"
        >
            <div className="space-y-1">
                <h2 id="verify-title" className="font-medium">
                    Periksa sesi ini
                </h2>
                <p className="text-sm text-muted-foreground">
                    Hitung uang yang diserahkan kasir, termasuk saldo awalnya,
                    lalu isi jumlahnya.
                </p>
                {correction !== 0 && (
                    <p className="text-sm">
                        {`Ada transaksi yang dibatalkan sesudah sesi ditutup. Uang yang seharusnya diterima sekarang ${formatRupiah(expected)}.`}
                    </p>
                )}
            </div>

            <Form
                action={`${base}/periksa`}
                method="post"
                errorBag="verifySession"
                options={{ preserveScroll: true }}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-1.5">
                            <Label htmlFor="verify-amount">
                                Uang yang diterima (Rp)
                            </Label>
                            <Input
                                id="verify-amount"
                                name="amount"
                                inputMode="numeric"
                                maxLength={20}
                                value={amount}
                                onChange={(event) =>
                                    setAmount(event.target.value)
                                }
                                onBlur={() =>
                                    received !== null &&
                                    setAmount(formatNumber(received))
                                }
                                required
                            />
                            <InputError message={errors.amount} />
                        </div>
                        {difference !== null && (
                            <p aria-live="polite" className="text-sm">
                                <span className="font-medium">
                                    {`${differenceText(difference)}. `}
                                </span>
                                {difference === 0
                                    ? 'Tidak ada yang dicatat di pembukuan.'
                                    : `Akan dicatat di Kas tunai sebagai ${difference < 0 ? 'Beban' : 'Pendapatan'} selisih kas.`}
                            </p>
                        )}
                        {(!agrees || errors.note) && (
                            <div className="grid gap-1.5">
                                <Label htmlFor="verify-note">Catatan</Label>
                                <Input
                                    id="verify-note"
                                    name="note"
                                    maxLength={noteMax}
                                    placeholder="mis. Satu lembar 10.000 rusak"
                                    required={!agrees}
                                />
                                <p className="text-xs text-muted-foreground">
                                    {`Wajib, karena berbeda dari hitungan kasir (${formatRupiah(counted)}).`}
                                </p>
                                <InputError message={errors.note} />
                            </div>
                        )}
                        <InputError message={errors.form} />
                        <p className="text-xs text-muted-foreground">
                            Sesi yang sudah diperiksa tidak bisa diubah lagi.
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" disabled={processing}>
                                <BadgeCheck />
                                {processing ? 'Menyimpan…' : 'Tandai diperiksa'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setReturning(true)}
                            >
                                <Undo2 />
                                Kembalikan ke kasir
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <FormDialog
                open={returning}
                onOpenChange={setReturning}
                title="Kembalikan ke kasir"
                description="Kasir akan menghitung ulang uangnya. Tulis apa yang perlu diperiksa."
            >
                <Form
                    action={`${base}/kembalikan`}
                    method="post"
                    errorBag="returnSession"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setReturning(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="return-note">Catatan</Label>
                                <Input
                                    id="return-note"
                                    name="note"
                                    maxLength={noteMax}
                                    placeholder="mis. Uang 50.000 kurang satu lembar"
                                    required
                                />
                                <InputError
                                    message={errors.note ?? errors.form}
                                />
                            </div>
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Mengirim…' : 'Kembalikan'}
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>
        </section>
    );
}
