import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import { CardFace } from '@/components/id-card/card-face';
import type { CardDesign, PrintCard } from '@/components/id-card/card-face';
import { CARD_HEIGHT, CARD_WIDTH } from '@/lib/id-card-layout';

type Props = {
    title: string;
    design: CardDesign;
    cards: PrintCard[];
    /** Peringatan, mis. jumlah yang belum berfoto. */
    notes: string[];
};

type Paper = 'A4' | 'PVC';

const PER_SHEET = 10;
const COLUMNS = 2;
/** Margin A4 agar 2 × 5 kartu berada di tengah (210 × 297 mm). */
const MARGIN_X = (210 - COLUMNS * CARD_WIDTH) / 2;
const MARGIN_Y = (297 - (PER_SHEET / COLUMNS) * CARD_HEIGHT) / 2;

function chunk<T>(items: T[], size: number): T[][] {
    const result: T[][] = [];

    for (let index = 0; index < items.length; index += size) {
        result.push(items.slice(index, index + size));
    }

    return result;
}

/**
 * Cetak kartu identitas (PRD-012 KT-2): A4 berisi 10 kartu (2 × 5, garis potong tipis) atau printer kartu PVC
 * (satu kartu per halaman 85,6 × 54 mm). Bila ada desain belakang: A4 halaman berikutnya berisi sisi belakang
 * dengan kolom ditukar (pas saat dicetak bolak-balik sisi panjang); PVC depan lalu belakang per kartu.
 */
export default function PrintIdCards({ title, design, cards, notes }: Props) {
    const [paper, setPaper] = useState<Paper>('A4');
    const hasBack = design.back !== null;

    return (
        <>
            <Head title={title} />
            <style>
                {(paper === 'A4'
                    ? '@page { size: A4 portrait; margin: 0; }'
                    : `@page { size: ${CARD_WIDTH}mm ${CARD_HEIGHT}mm; margin: 0; }`) +
                    // Latar desain & pita warna ikut tercetak (peramban biasanya membuang warna latar).
                    ' * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }'}
            </style>

            <div className="space-y-3 p-4 print:hidden">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-lg font-semibold">{title}</h1>
                        <p className="text-sm text-neutral-600">
                            {cards.length} kartu
                            {hasBack ? ' · dengan sisi belakang' : ''}. Di
                            dialog cetak pilih skala 100% (bukan &quot;Sesuaikan
                            halaman&quot;).
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex h-12 items-center gap-2 rounded-md bg-primary px-6 text-base font-medium text-primary-foreground hover:bg-primary-active"
                    >
                        <Printer className="size-4" />
                        Cetak / simpan PDF
                    </button>
                </div>
                <div
                    role="radiogroup"
                    aria-label="Kertas"
                    className="flex flex-wrap items-center gap-2 text-sm"
                >
                    <span className="text-neutral-600">Kertas:</span>
                    {(
                        [
                            ['A4', 'A4 (10 kartu, digunting)'],
                            ['PVC', 'Printer kartu PVC'],
                        ] as const
                    ).map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            role="radio"
                            aria-checked={paper === value}
                            onClick={() => setPaper(value)}
                            className={
                                paper === value
                                    ? 'rounded-md border border-primary bg-primary/10 px-3 py-1.5 font-medium text-primary'
                                    : 'rounded-md border px-3 py-1.5 text-neutral-700 hover:bg-neutral-100'
                            }
                        >
                            {label}
                        </button>
                    ))}
                </div>
                {hasBack && paper === 'A4' && (
                    <p className="text-sm text-neutral-600">
                        Cetak bolak-balik (balik pada sisi panjang). Halaman
                        genap berisi sisi belakang.
                    </p>
                )}
                {notes.map((note) => (
                    <p key={note} className="text-sm text-amber-700">
                        {note}
                    </p>
                ))}
            </div>

            {/* Halaman dirata (tanpa pembungkus) supaya halaman terakhir tidak memicu lembar kosong saat dicetak. */}
            <div className="flex flex-col items-center gap-6 pb-8 print:block print:gap-0 print:p-0">
                {paper === 'A4'
                    ? chunk(cards, PER_SHEET).flatMap((sheet, index) => [
                          <Sheet key={`depan-${index}`}>
                              {sheet.map((card) => (
                                  <Cut key={card.key}>
                                      <CardFace
                                          card={card}
                                          design={design}
                                          side="front"
                                      />
                                  </Cut>
                              ))}
                          </Sheet>,
                          ...(hasBack
                              ? [
                                    <Sheet key={`belakang-${index}`}>
                                        {/* Kolom ditukar per baris supaya pas dengan sisi depannya. */}
                                        {chunk(
                                            Array.from(
                                                { length: PER_SHEET },
                                                (_, slot) =>
                                                    sheet[slot] ?? null,
                                            ),
                                            COLUMNS,
                                        ).flatMap((row, rowIndex) =>
                                            [...row]
                                                .reverse()
                                                .map((card, column) => (
                                                    <Cut
                                                        key={`${rowIndex}-${column}`}
                                                        empty={card === null}
                                                    >
                                                        {card && (
                                                            <CardFace
                                                                card={null}
                                                                design={design}
                                                                side="back"
                                                            />
                                                        )}
                                                    </Cut>
                                                )),
                                        )}
                                    </Sheet>,
                                ]
                              : []),
                      ])
                    : cards.flatMap((card) =>
                          (hasBack
                              ? (['front', 'back'] as const)
                              : (['front'] as const)
                          ).map((side) => (
                              <div
                                  key={`${card.key}-${side}`}
                                  className="overflow-hidden shadow print:break-after-page print:shadow-none print:last:break-after-auto"
                                  style={{
                                      width: `${CARD_WIDTH}mm`,
                                      height: `${CARD_HEIGHT}mm`,
                                  }}
                              >
                                  <CardFace
                                      card={side === 'front' ? card : null}
                                      design={design}
                                      side={side}
                                  />
                              </div>
                          )),
                      )}
            </div>
        </>
    );
}

function Sheet({ children }: { children: React.ReactNode }) {
    return (
        <div
            className="overflow-hidden bg-white shadow print:break-after-page print:shadow-none print:last:break-after-auto"
            style={{
                width: '210mm',
                height: '297mm',
                paddingTop: `${MARGIN_Y}mm`,
                paddingLeft: `${MARGIN_X}mm`,
                boxSizing: 'border-box',
            }}
        >
            <div
                className="grid"
                style={{
                    gridTemplateColumns: `repeat(${COLUMNS}, ${CARD_WIDTH}mm)`,
                    gridAutoRows: `${CARD_HEIGHT}mm`,
                }}
            >
                {children}
            </div>
        </div>
    );
}

/** Kotak kartu dengan garis potong tipis (outline tidak mengubah ukuran). */
function Cut({
    children,
    empty = false,
}: {
    children?: React.ReactNode;
    empty?: boolean;
}) {
    return (
        <div
            style={{
                width: `${CARD_WIDTH}mm`,
                height: `${CARD_HEIGHT}mm`,
                outline: empty ? 'none' : '0.1mm dashed #b5b5b5',
            }}
        >
            {children}
        </div>
    );
}
