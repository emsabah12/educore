import { Head, router } from '@inertiajs/react';
import { ImageOff, Printer, RefreshCcw } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import Heading from '@/components/heading';
import { DesignPanel } from '@/components/id-card/design-panel';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Kind = 'siswa' | 'pegawai';

type Person = {
    id: string;
    name: string;
    number: string | null;
    /** Siswa: NISN; pegawai: jabatan. */
    extra: string | null;
    hasPhoto: boolean;
    printedAt: string | null;
};

type Props = {
    kind: Kind;
    tabs: Record<Kind, boolean>;
    organizations: { value: string; label: string }[];
    organizationId: string | null;
    classes: { value: string; label: string }[];
    classId: string | null;
    /** Siswa: akhir tahun ajaran kelas. */
    validUntil: string | null;
    yearLabel: string | null;
    today?: string;
    people: Person[];
    design: {
        front: string | null;
        back: string | null;
        textColor: 'GELAP' | 'PUTIH';
    } | null;
    urls: { designSave: string; print: string; replace: string };
    csrfToken: string;
};

const BASE: Record<Kind, string> = {
    siswa: '/kartu/siswa',
    pegawai: '/kartu/pegawai',
};

const longDate = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long' });
const shortDate = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' });

function formatDate(value: string): string {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    return longDate.format(new Date(year, month - 1, day));
}

/**
 * Master data → Cetak kartu (PRD-012 KT-2): pilih lembaga (& kelas untuk siswa), centang orang, cetak di tab baru
 * (A4 10 kartu atau printer PVC dipilih di halaman cetak). Desain kartu per lembaga di bagian bawah.
 */
export default function IdCardsIndex({
    kind,
    tabs,
    organizations,
    organizationId,
    classes,
    classId,
    validUntil,
    yearLabel,
    today,
    people,
    design,
    urls,
    csrfToken,
}: Props) {
    const [selected, setSelected] = useState<Set<string>>(
        () => new Set(people.map((person) => person.id)),
    );
    const [until, setUntil] = useState('');
    const noun = kind === 'siswa' ? 'siswa' : 'pegawai';
    const tabOptions = (
        [
            { value: 'siswa', label: 'Kartu siswa' },
            { value: 'pegawai', label: 'Kartu pegawai' },
        ] as const
    ).filter((tab) => tabs[tab.value]);

    const visit = (params: Record<string, string | undefined>) =>
        router.get(BASE[kind], params, { replace: true });

    const allChecked = people.length > 0 && selected.size === people.length;
    const withoutPhoto = people.filter(
        (person) => selected.has(person.id) && !person.hasPhoto,
    ).length;
    const canPrint =
        selected.size > 0 &&
        (kind === 'siswa' ? validUntil !== null : until !== '');

    return (
        <>
            <Head title="Cetak kartu" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <Heading
                    title="Cetak kartu"
                    description="Kartu identitas berfoto dengan QR cek keaslian. Pilih kertas A4 (10 kartu) atau printer kartu PVC di halaman cetak."
                />

                {tabOptions.length > 1 && (
                    <PageTabs
                        label="Jenis kartu"
                        tabs={tabOptions}
                        value={kind}
                        onChange={(value) => router.get(BASE[value])}
                    />
                )}

                {organizations.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Belum ada lembaga yang kartu {noun}-nya bisa Anda cetak
                        dari lembaga kerja ini.
                    </p>
                ) : (
                    <>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(14rem,1fr))] gap-3 rounded-xl border p-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="card-lembaga">Lembaga</Label>
                                <select
                                    id="card-lembaga"
                                    className={selectClass}
                                    value={organizationId ?? ''}
                                    onChange={(event) =>
                                        visit({ lembaga: event.target.value })
                                    }
                                >
                                    {organizations.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            {kind === 'siswa' && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="card-kelas">
                                        Kelas
                                        {yearLabel ? ` (${yearLabel})` : ''}
                                    </Label>
                                    <select
                                        id="card-kelas"
                                        className={selectClass}
                                        value={classId ?? ''}
                                        disabled={classes.length === 0}
                                        onChange={(event) =>
                                            visit({
                                                lembaga:
                                                    organizationId ?? undefined,
                                                kelas: event.target.value,
                                            })
                                        }
                                    >
                                        {classes.length === 0 && (
                                            <option value="">
                                                Belum ada kelas di tahun ajaran
                                                berjalan
                                            </option>
                                        )}
                                        {classes.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}
                            {kind === 'pegawai' ? (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="card-berlaku">
                                        Berlaku sampai
                                    </Label>
                                    <Input
                                        id="card-berlaku"
                                        type="date"
                                        min={today}
                                        value={until}
                                        onChange={(event) =>
                                            setUntil(event.target.value)
                                        }
                                    />
                                </div>
                            ) : (
                                validUntil && (
                                    <div className="grid content-end gap-1.5 text-sm">
                                        <span className="text-muted-foreground">
                                            Berlaku sampai
                                        </span>
                                        <span className="font-medium">
                                            {formatDate(validUntil)} (akhir
                                            tahun ajaran)
                                        </span>
                                    </div>
                                )
                            )}
                        </div>

                        {/* Urutan kerja (permintaan owner): atur desain lembaga dulu, baru pilih orang & cetak. */}
                        {design && organizationId && (
                            <DesignPanel
                                design={{
                                    frontUrl: design.front,
                                    backUrl: design.back,
                                    textColor: design.textColor,
                                }}
                                saveUrl={urls.designSave}
                                organizationId={organizationId}
                            />
                        )}

                        <section className="space-y-3 rounded-xl border p-4">
                            {people.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {kind === 'siswa'
                                        ? 'Belum ada siswa di kelas ini.'
                                        : 'Belum ada pegawai aktif berpenempatan di lembaga ini.'}
                                </p>
                            ) : (
                                <>
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div className="flex items-center gap-2">
                                            <Checkbox
                                                id="card-all"
                                                checked={allChecked}
                                                onCheckedChange={(value) =>
                                                    setSelected(
                                                        value === true
                                                            ? new Set(
                                                                  people.map(
                                                                      (
                                                                          person,
                                                                      ) =>
                                                                          person.id,
                                                                  ),
                                                              )
                                                            : new Set(),
                                                    )
                                                }
                                            />
                                            <Label htmlFor="card-all">
                                                Pilih semua ({selected.size}/
                                                {people.length})
                                            </Label>
                                        </div>

                                        {/* Form biasa ke tab baru: halaman cetak bisa dicetak tanpa meninggalkan daftar ini. */}
                                        <form
                                            method="post"
                                            action={urls.print}
                                            target="_blank"
                                        >
                                            <input
                                                type="hidden"
                                                name="_token"
                                                value={csrfToken}
                                            />
                                            <input
                                                type="hidden"
                                                name={
                                                    kind === 'siswa'
                                                        ? 'kelas'
                                                        : 'lembaga'
                                                }
                                                value={
                                                    (kind === 'siswa'
                                                        ? classId
                                                        : organizationId) ?? ''
                                                }
                                            />
                                            {kind === 'pegawai' && (
                                                <input
                                                    type="hidden"
                                                    name="berlaku"
                                                    value={until}
                                                />
                                            )}
                                            {!allChecked &&
                                                [...selected].map((id) => (
                                                    <input
                                                        key={id}
                                                        type="hidden"
                                                        name={`${kind}[]`}
                                                        value={id}
                                                    />
                                                ))}
                                            <Button
                                                type="submit"
                                                disabled={!canPrint}
                                            >
                                                <Printer />
                                                Cetak {selected.size} kartu
                                            </Button>
                                        </form>
                                    </div>

                                    {kind === 'pegawai' && until === '' && (
                                        <p className="text-sm text-muted-foreground">
                                            Isi tanggal masa berlaku dulu.
                                        </p>
                                    )}
                                    {withoutPhoto > 0 && (
                                        <p className="text-sm text-amber-700 dark:text-amber-300">
                                            {withoutPhoto} {noun} terpilih belum
                                            berfoto. Kartunya tetap dicetak
                                            dengan tulisan &quot;Foto belum
                                            ada&quot;.
                                        </p>
                                    )}

                                    <ul className="divide-y rounded-lg border">
                                        {people.map((person) => (
                                            <li
                                                key={person.id}
                                                className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-sm"
                                            >
                                                <Checkbox
                                                    id={`card-${person.id}`}
                                                    checked={selected.has(
                                                        person.id,
                                                    )}
                                                    onCheckedChange={(
                                                        value,
                                                    ) => {
                                                        const next = new Set(
                                                            selected,
                                                        );

                                                        if (value === true) {
                                                            next.add(person.id);
                                                        } else {
                                                            next.delete(
                                                                person.id,
                                                            );
                                                        }

                                                        setSelected(next);
                                                    }}
                                                />
                                                <label
                                                    htmlFor={`card-${person.id}`}
                                                    className="min-w-0 flex-1"
                                                >
                                                    <span className="block font-medium">
                                                        {person.name}
                                                    </span>
                                                    <span className="block text-muted-foreground">
                                                        {[
                                                            person.number,
                                                            person.extra,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ') ||
                                                            'Belum ada nomor induk'}
                                                    </span>
                                                </label>
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {!person.hasPhoto && (
                                                        <Badge variant="outline">
                                                            <ImageOff />
                                                            Belum berfoto
                                                        </Badge>
                                                    )}
                                                    {person.printedAt && (
                                                        <>
                                                            <Badge variant="secondary">
                                                                Dicetak{' '}
                                                                {shortDate.format(
                                                                    new Date(
                                                                        person.printedAt,
                                                                    ),
                                                                )}
                                                            </Badge>
                                                            <ConfirmAction
                                                                trigger={
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="ghost"
                                                                    >
                                                                        <RefreshCcw />
                                                                        Kode
                                                                        baru
                                                                    </Button>
                                                                }
                                                                title="Batalkan kartu lama?"
                                                                description={`QR pada kartu ${person.name} yang sudah tercetak akan tertulis TIDAK BERLAKU saat dipindai (mis. kartu hilang). Cetak ulang kartunya untuk mendapat kode baru.`}
                                                                action={urls.replace.replace(
                                                                    '{id}',
                                                                    person.id,
                                                                )}
                                                                hidden={{
                                                                    organization_id:
                                                                        organizationId ??
                                                                        '',
                                                                }}
                                                                confirmLabel="Batalkan kartu lama"
                                                            />
                                                        </>
                                                    )}
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            )}
                        </section>
                    </>
                )}
            </div>
        </>
    );
}
