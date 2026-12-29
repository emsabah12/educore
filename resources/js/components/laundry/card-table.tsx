export type CardCell =
    | 'LUNAS'
    | 'TERLAMBAT'
    | 'BELUM'
    | 'BATAL'
    | 'BELUM_DITAGIH'
    | '';

export type CardRow = {
    enrollment_id: string;
    name: string;
    student_number: string | null;
    class: string;
    cells: CardCell[];
};

/** Simbol selalu berbeda bentuk, jadi tetap terbaca saat dicetak hitam putih. */
const symbols: Record<
    Exclude<CardCell, ''>,
    { mark: string; label: string; className: string }
> = {
    LUNAS: {
        mark: '✓',
        label: 'Lunas',
        className: 'text-emerald-700 dark:text-emerald-400',
    },
    TERLAMBAT: {
        mark: '⚠',
        label: 'Lewat jatuh tempo',
        className: 'text-amber-700 dark:text-amber-400',
    },
    BELUM: {
        mark: '○',
        label: 'Belum jatuh tempo',
        className: 'text-muted-foreground',
    },
    BATAL: {
        mark: '✕',
        label: 'Tagihan dibatalkan',
        className: 'text-destructive',
    },
    BELUM_DITAGIH: {
        mark: '·',
        label: 'Belum ditagih',
        className: 'text-muted-foreground',
    },
};

const monthLabel = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        month: 'short',
        year: '2-digit',
    });

export function CardLegend({ print = false }: { print?: boolean }) {
    return (
        <ul
            className={
                'flex flex-wrap gap-x-4 gap-y-1 text-xs ' +
                (print ? '' : 'text-muted-foreground')
            }
        >
            {Object.values(symbols).map((symbol) => (
                <li key={symbol.label} className="whitespace-nowrap">
                    <span
                        aria-hidden
                        className={
                            'mr-1 font-bold ' + (print ? '' : symbol.className)
                        }
                    >
                        {symbol.mark}
                    </span>
                    {symbol.label}
                </li>
            ))}
        </ul>
    );
}

/** Tabel Kartu Laundri (PRD-014 §10): santri × bulan. Di HP, kolom nama tetap terlihat saat digeser. */
export function CardTable({
    months,
    rows,
    print = false,
}: {
    months: string[];
    rows: CardRow[];
    print?: boolean;
}) {
    const line = print ? 'border border-black' : 'border-b';

    return (
        <div className={print ? '' : 'overflow-x-auto rounded-xl border'}>
            <table
                className={
                    'w-full border-collapse ' +
                    (print ? 'text-[9pt]' : 'text-sm')
                }
            >
                <thead>
                    <tr
                        className={print ? '' : 'text-xs text-muted-foreground'}
                    >
                        {print && (
                            <th className={`${line} w-8 p-1 text-center`}>
                                No
                            </th>
                        )}
                        <th
                            className={
                                `${line} text-left font-medium ` +
                                (print
                                    ? 'p-1'
                                    : 'sticky left-0 z-10 min-w-36 bg-card p-3')
                            }
                        >
                            Santri
                        </th>
                        {months.map((month) => (
                            <th
                                key={month}
                                className={
                                    `${line} text-center font-medium whitespace-nowrap ` +
                                    (print ? 'p-1' : 'px-2 py-3')
                                }
                            >
                                {monthLabel(month)}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr
                            key={row.enrollment_id}
                            className={print ? 'break-inside-avoid' : ''}
                        >
                            {print && (
                                <td className={`${line} p-1 text-center`}>
                                    {index + 1}
                                </td>
                            )}
                            <th
                                scope="row"
                                className={
                                    `${line} text-left font-medium ` +
                                    (print
                                        ? 'p-1'
                                        : 'sticky left-0 z-10 max-w-48 bg-card p-3')
                                }
                            >
                                <span className="break-words">{row.name}</span>
                                <span
                                    className={
                                        'block text-xs font-normal break-words ' +
                                        (print ? '' : 'text-muted-foreground')
                                    }
                                >
                                    {[row.student_number, row.class]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                            </th>
                            {row.cells.map((cell, position) => {
                                const symbol = cell ? symbols[cell] : null;

                                return (
                                    <td
                                        key={months[position]}
                                        title={symbol?.label}
                                        className={
                                            `${line} text-center font-bold ` +
                                            (print ? 'p-1' : 'px-2 py-3 ') +
                                            (print
                                                ? ''
                                                : (symbol?.className ?? ''))
                                        }
                                    >
                                        {symbol && (
                                            <>
                                                <span aria-hidden>
                                                    {symbol.mark}
                                                </span>
                                                <span className="sr-only">
                                                    {symbol.label}
                                                </span>
                                            </>
                                        )}
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
