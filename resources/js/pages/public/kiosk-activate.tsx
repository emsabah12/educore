import { Form, Head } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * Aktivasi perangkat kios presensi (PRD-001 §22.2, HR-11b): masukkan kode 8 karakter dari halaman
 * Presensi pegawai → Kios presensi. Sesudahnya perangkat ini diingat lewat cookie tanpa perlu login.
 */
export default function KioskActivate({
    disconnected,
}: {
    disconnected: boolean;
}) {
    return (
        <>
            <Head title="Aktivasi kios presensi" />

            <div className="space-y-5">
                {disconnected && (
                    <div className="flex gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                        <p>
                            Perangkat ini sudah tidak terdaftar (dicabut atau
                            dibuatkan kode baru). Masukkan kode aktivasi yang
                            baru.
                        </p>
                    </div>
                )}

                <Form
                    action="/kios-presensi/aktivasi"
                    method="post"
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="code">Kode aktivasi</Label>
                                <Input
                                    id="code"
                                    name="code"
                                    autoFocus
                                    autoComplete="off"
                                    autoCapitalize="characters"
                                    spellCheck={false}
                                    placeholder="mis. K7P2-9XQM"
                                    className="text-center font-mono text-lg tracking-widest uppercase"
                                />
                                <InputError message={errors.code} />
                            </div>
                            <Button
                                type="submit"
                                className="w-full"
                                disabled={processing}
                            >
                                {processing
                                    ? 'Memeriksa…'
                                    : 'Aktifkan perangkat'}
                            </Button>
                        </>
                    )}
                </Form>

                <p className="text-xs text-muted-foreground">
                    Kode didapat dari petugas presensi (Presensi pegawai → Kios
                    presensi), berlaku 24 jam dan hanya sekali pakai. Pasang
                    pembaca kartu USB 13,56 MHz di perangkat ini.
                </p>
            </div>
        </>
    );
}

KioskActivate.layout = {
    title: 'Kios presensi pegawai',
    description: 'Aktifkan perangkat ini sebagai kios tap kartu',
};
