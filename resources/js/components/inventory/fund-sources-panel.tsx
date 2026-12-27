import { Form, router } from '@inertiajs/react';
import { Pencil, Plus, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type FundSourceRow = {
    id: string;
    code: string;
    name: string;
    is_active: boolean;
    used: boolean;
};

const BASE = '/sarpras/pengaturan/sumber-dana';

/**
 * Sumber dana aset (PRD-013 §21.2, OD-IV-74): dari mana uang pembelian barang (BOS, Komite, Yayasan, ...). Dipakai di
 * penerimaan & data aset, dicetak di kolom Keterangan KIR format pemerintah.
 */
export function FundSourcesPanel({ sources }: { sources: FundSourceRow[] }) {
    const [editing, setEditing] = useState<FundSourceRow | 'new' | null>(null);

    return (
        <section aria-label="Sumber dana" className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <Heading
                    variant="small"
                    title="Sumber dana aset"
                    description="Dari mana uang pembelian barang, mis. BOS, Komite, Yayasan. Berbeda dari sumber perolehan (Pembelian/Hibah/Wakaf/Sewa). Dicetak di kolom Keterangan KIR format pemerintah."
                />
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            router.post(
                                `${BASE}/isi-contoh`,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        <Sparkles />
                        Isi contoh
                    </Button>
                    <Button type="button" onClick={() => setEditing('new')}>
                        <Plus />
                        Tambah sumber dana
                    </Button>
                </div>
            </div>

            {sources.length === 0 ? (
                <p className="rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground">
                    Belum ada sumber dana. Tekan Isi contoh atau Tambah.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {sources.map((source) => (
                        <li
                            key={source.id}
                            className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                        >
                            <div className="min-w-0">
                                <p className="font-medium break-words">
                                    {source.name}{' '}
                                    <span className="font-mono text-xs text-muted-foreground">
                                        {source.code}
                                    </span>
                                </p>
                                {!source.is_active && (
                                    <Badge variant="secondary">Nonaktif</Badge>
                                )}
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setEditing(source)}
                                >
                                    <Pencil />
                                    Ubah
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            `${BASE}/${source.id}/status`,
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {source.is_active
                                        ? 'Nonaktifkan'
                                        : 'Aktifkan'}
                                </Button>
                                {!source.used && (
                                    <ConfirmAction
                                        trigger={
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                            >
                                                Hapus
                                            </Button>
                                        }
                                        title={`Hapus sumber dana ${source.name}?`}
                                        description="Hanya sumber dana yang belum dipakai aset atau penerimaan yang bisa dihapus."
                                        action={`${BASE}/${source.id}`}
                                        method="delete"
                                        confirmLabel="Hapus"
                                    />
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            <FormDialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    editing === 'new'
                        ? 'Tambah sumber dana'
                        : 'Ubah sumber dana'
                }
            >
                {editing !== null && (
                    <Form
                        action={
                            editing === 'new' ? BASE : `${BASE}/${editing.id}`
                        }
                        method={editing === 'new' ? 'post' : 'put'}
                        errorBag="fundSource"
                        options={{ preserveScroll: true }}
                        onSuccess={() => setEditing(null)}
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-1.5 sm:max-w-48">
                                    <Label htmlFor="fund-source-code">
                                        Kode
                                    </Label>
                                    <Input
                                        id="fund-source-code"
                                        name="code"
                                        required
                                        maxLength={20}
                                        placeholder="mis. BOS"
                                        defaultValue={
                                            editing === 'new'
                                                ? ''
                                                : editing.code
                                        }
                                    />
                                    <InputError message={errors.code} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="fund-source-name">
                                        Nama
                                    </Label>
                                    <Input
                                        id="fund-source-name"
                                        name="name"
                                        required
                                        maxLength={60}
                                        placeholder="mis. Dana BOS"
                                        defaultValue={
                                            editing === 'new'
                                                ? ''
                                                : editing.name
                                        }
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <Button type="submit" disabled={processing}>
                                    Simpan
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </FormDialog>
        </section>
    );
}
