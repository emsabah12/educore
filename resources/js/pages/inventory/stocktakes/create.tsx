import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Room = { value: string; label: string; assets: number };

/**
 * Buat sesi opname (PRD-013 §12.2 butir 1, IV-8a): lembaga, nama sesi, ruangan (bawaan semua ruangan yang berisi
 * barang aktif lembaga itu).
 */
export default function StocktakeCreate({
    organizations,
}: {
    organizations: { value: string; label: string }[];
}) {
    const [organization, setOrganization] = useState(
        organizations.length === 1 ? organizations[0].value : '',
    );
    const [rooms, setRooms] = useState<Room[]>([]);
    const [chosen, setChosen] = useState<string[]>([]);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);

    useEffect(() => {
        if (organization === '') {
            return;
        }

        const controller = new AbortController();
        setLoading(true);
        setLoadError(null);
        fetch(
            `/sarpras/opname/ruangan?lembaga=${encodeURIComponent(organization)}`,
            {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            },
        )
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error();
                }

                const data = (await response.json()) as { rooms: Room[] };
                setRooms(data.rooms);
                setChosen(data.rooms.map((room) => room.value));
            })
            .catch((error: unknown) => {
                if ((error as Error).name !== 'AbortError') {
                    setLoadError('Daftar ruangan gagal dimuat. Coba lagi.');
                }
            })
            .finally(() => setLoading(false));

        return () => controller.abort();
    }, [organization]);

    const assets = rooms
        .filter((room) => chosen.includes(room.value))
        .reduce((sum, room) => sum + room.assets, 0);

    return (
        <>
            <Head title="Buat sesi opname" />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/opname"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke stok opname
                </Link>

                <Heading
                    title="Buat sesi opname"
                    description="Barang aktif di ruangan terpilih dipotret saat ini. Petugas & PIC lalu mengisi lembar tiap ruangan."
                />

                <Form
                    action="/sarpras/opname"
                    method="post"
                    errorBag="stocktake"
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <section className="space-y-4 rounded-xl border p-4">
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Lembaga
                                    <select
                                        name="organization_id"
                                        className={selectClass}
                                        value={organization}
                                        onChange={(event) => {
                                            setOrganization(event.target.value);
                                            setRooms([]);
                                            setChosen([]);
                                        }}
                                        required
                                    >
                                        <option value="">Pilih lembaga</option>
                                        {organizations.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                    <span className="text-xs font-normal text-muted-foreground">
                                        Termasuk barang lembaga di bawahnya.
                                    </span>
                                    <InputError
                                        message={errors.organization_id}
                                    />
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Nama sesi
                                    <Input
                                        name="title"
                                        maxLength={100}
                                        placeholder="Mis. Opname akhir semester ganjil 2026/2027"
                                        required
                                    />
                                    <InputError message={errors.title} />
                                </label>
                            </section>

                            {organization !== '' && (
                                <section className="space-y-3 rounded-xl border p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h2 className="text-base font-semibold">
                                            Ruangan ({chosen.length} dari{' '}
                                            {rooms.length})
                                        </h2>
                                        {rooms.length > 0 && (
                                            <div className="flex gap-2">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setChosen(
                                                            rooms.map(
                                                                (room) =>
                                                                    room.value,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    Semua
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setChosen([])
                                                    }
                                                >
                                                    Kosongkan
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                    {loading && (
                                        <p className="text-sm text-muted-foreground">
                                            Memuat ruangan…
                                        </p>
                                    )}
                                    <InputError
                                        message={loadError ?? errors.rooms}
                                    />
                                    {!loading &&
                                        rooms.length === 0 &&
                                        !loadError && (
                                            <p className="text-sm text-muted-foreground">
                                                Lembaga ini belum punya barang
                                                aktif.
                                            </p>
                                        )}
                                    <ul className="divide-y rounded-lg border">
                                        {rooms.map((room) => (
                                            <li key={room.value}>
                                                <label className="flex min-h-12 cursor-pointer items-center gap-3 px-3 py-2 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        name="rooms[]"
                                                        value={room.value}
                                                        className="size-4 accent-primary"
                                                        checked={chosen.includes(
                                                            room.value,
                                                        )}
                                                        onChange={(event) =>
                                                            setChosen(
                                                                (current) =>
                                                                    event.target
                                                                        .checked
                                                                        ? [
                                                                              ...current,
                                                                              room.value,
                                                                          ]
                                                                        : current.filter(
                                                                              (
                                                                                  id,
                                                                              ) =>
                                                                                  id !==
                                                                                  room.value,
                                                                          ),
                                                            )
                                                        }
                                                    />
                                                    <span className="min-w-0 flex-1 break-words">
                                                        {room.label}
                                                    </span>
                                                    <span className="shrink-0 text-xs text-muted-foreground">
                                                        {room.assets} barang
                                                    </span>
                                                </label>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            )}

                            <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                                <p className="text-sm text-muted-foreground">
                                    {assets} barang di {chosen.length} ruangan
                                </p>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing ||
                                        loading ||
                                        chosen.length === 0
                                    }
                                >
                                    {processing ? 'Membuka…' : 'Buka sesi'}
                                </Button>
                            </section>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
