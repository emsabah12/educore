import { Form, Head } from '@inertiajs/react';
import { Pencil, Plus, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Kind = 'ASET' | 'HABIS_PAKAI';

type Category = {
    id: string;
    code: string;
    name: string;
    kind: Kind;
    is_active: boolean;
};

type Props = {
    kinds: { value: Kind; label: string }[];
    categories: Category[];
};

const BASE_URL = '/sarpras/kategori';
const KINDS = ['ASET', 'HABIS_PAKAI'] as const;

/**
 * Pengaturan → Kategori barang (PRD-013 §5.1). Berlaku untuk seluruh yayasan; kode tetap karena dipakai di kode
 * barang. Tidak ada hapus, hanya nonaktifkan. Hak akses sudah dicek server.
 */
export default function InventoryCategories({ kinds, categories }: Props) {
    const [tab, setTab] = usePageTab(KINDS, 'ASET', 'jenis');
    const [creating, setCreating] = useState(false);
    const shown = categories.filter((category) => category.kind === tab);
    const kindLabel = (value: Kind) =>
        kinds.find((kind) => kind.value === value)?.label ?? value;

    return (
        <>
            <Head title="Kategori barang" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Kategori barang"
                        description="Pengelompokan barang sarpras untuk seluruh yayasan. Kode kategori ikut membentuk kode barang."
                    />
                    <div className="flex flex-wrap gap-2">
                        <ConfirmAction
                            trigger={
                                <Button type="button" variant="outline">
                                    <Sparkles />
                                    Isi contoh
                                </Button>
                            }
                            title="Isi kategori contoh?"
                            description="Menambahkan kategori umum (Elektronik, Komputer, Furnitur, ATK, Kebersihan, dan lainnya) yang kode dan namanya belum ada. Kategori yang sudah ada tidak diubah."
                            action={`${BASE_URL}/isi-contoh`}
                            confirmLabel="Isi contoh"
                            destructive={false}
                            errorBag="defaults"
                        />
                        <Button type="button" onClick={() => setCreating(true)}>
                            <Plus />
                            Tambah kategori
                        </Button>
                    </div>
                </div>

                <PageTabs
                    label="Jenis kategori"
                    value={tab}
                    onChange={setTab}
                    tabs={kinds.map((kind) => ({
                        value: kind.value,
                        label: kind.label,
                        badge: categories.filter(
                            (category) => category.kind === kind.value,
                        ).length,
                    }))}
                />

                <section
                    aria-label={`Kategori ${kindLabel(tab).toLowerCase()}`}
                    className="rounded-xl border"
                >
                    {shown.length === 0 ? (
                        <p className="p-4 text-sm text-muted-foreground">
                            Belum ada kategori {kindLabel(tab).toLowerCase()}.
                            Tambahkan lewat tombol Tambah kategori, atau pakai
                            Isi contoh.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {shown.map((category) => (
                                <CategoryRow
                                    key={category.id}
                                    category={category}
                                    kinds={kinds}
                                />
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <FormDialog
                open={creating}
                onOpenChange={setCreating}
                title="Tambah kategori"
            >
                <Form
                    action={BASE_URL}
                    method="post"
                    errorBag="create"
                    resetOnSuccess
                    options={{ preserveScroll: true }}
                    onSuccess={() => setCreating(false)}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="category-code">Kode</Label>
                                <Input
                                    id="category-code"
                                    name="code"
                                    placeholder="mis. ELK"
                                    maxLength={10}
                                    className="uppercase"
                                    required
                                />
                                <p className="text-xs text-muted-foreground">
                                    2–10 huruf atau angka. Tidak bisa diubah
                                    setelah disimpan.
                                </p>
                                <InputError message={errors.code} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="category-name">Nama</Label>
                                <Input
                                    id="category-name"
                                    name="name"
                                    placeholder="mis. Elektronik"
                                    maxLength={60}
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <KindSelect
                                id="category-kind"
                                kinds={kinds}
                                defaultValue={tab}
                                error={errors.kind}
                            />
                            <Button type="submit" disabled={processing}>
                                <Plus />
                                Tambah
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>
        </>
    );
}

function CategoryRow({
    category,
    kinds,
}: {
    category: Category;
    kinds: Props['kinds'];
}) {
    const [editing, setEditing] = useState(false);
    const url = `${BASE_URL}/${category.id}`;

    return (
        <li className="flex flex-wrap items-start justify-between gap-3 p-4">
            <div className="min-w-0 space-y-1">
                <p
                    className={
                        'font-medium break-words ' +
                        (category.is_active ? '' : 'text-muted-foreground')
                    }
                >
                    {category.name}
                </p>
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className="font-mono text-xs text-muted-foreground">
                        {category.code}
                    </span>
                    {!category.is_active && (
                        <Badge variant="outline">Nonaktif</Badge>
                    )}
                </div>
            </div>

            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setEditing(true)}
                >
                    <Pencil />
                    Ubah
                </Button>
                {category.is_active ? (
                    <ConfirmAction
                        trigger={
                            <Button type="button" variant="outline" size="sm">
                                Nonaktifkan
                            </Button>
                        }
                        title={`Nonaktifkan ${category.name}?`}
                        description="Kategori ini tidak bisa dipilih untuk barang baru. Barang lama yang memakainya tetap tersimpan."
                        action={`${url}/nonaktifkan`}
                        confirmLabel="Ya, nonaktifkan"
                        errorBag={`status-${category.id}`}
                    />
                ) : (
                    <ConfirmAction
                        trigger={
                            <Button type="button" variant="outline" size="sm">
                                Aktifkan kembali
                            </Button>
                        }
                        title={`Aktifkan kembali ${category.name}?`}
                        description="Kategori ini bisa dipilih lagi untuk barang baru."
                        action={`${url}/aktifkan`}
                        confirmLabel="Aktifkan"
                        destructive={false}
                        errorBag={`status-${category.id}`}
                    />
                )}
            </div>

            <FormDialog
                open={editing}
                onOpenChange={setEditing}
                title={`Ubah kategori ${category.code}`}
                description="Kode tidak bisa diubah."
            >
                <Form
                    action={url}
                    method="patch"
                    errorBag={`edit-${category.id}`}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setEditing(false)}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`name-${category.id}`}>
                                    Nama
                                </Label>
                                <Input
                                    id={`name-${category.id}`}
                                    name="name"
                                    defaultValue={category.name}
                                    maxLength={60}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <KindSelect
                                id={`kind-${category.id}`}
                                kinds={kinds}
                                defaultValue={category.kind}
                                error={errors.kind}
                            />
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={processing}>
                                    Simpan
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditing(false)}
                                >
                                    Batal
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>
        </li>
    );
}

function KindSelect({
    id,
    kinds,
    defaultValue,
    error,
}: {
    id: string;
    kinds: Props['kinds'];
    defaultValue: Kind;
    error?: string;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>Jenis</Label>
            <select
                id={id}
                name="kind"
                defaultValue={defaultValue}
                className={selectClass}
            >
                {kinds.map((kind) => (
                    <option key={kind.value} value={kind.value}>
                        {kind.label}
                    </option>
                ))}
            </select>
            <p className="text-xs text-muted-foreground">
                Aset tetap dicatat per unit atau kolektif; habis pakai dicatat
                sebagai stok.
            </p>
            <InputError message={error} />
        </div>
    );
}
