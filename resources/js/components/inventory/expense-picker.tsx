import { Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatDate, formatRupiah } from '@/components/inventory/format';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/** Ringkasan pengeluaran Keuangan yang direalisasi (kontrak ExpenseLinks; tanpa lampiran/bukti/pengaju). */
export type ExpenseSummary = {
    id: string;
    organization_id: string | null;
    cash: string;
    category: string;
    description: string;
    realized_on: string;
    amount: number;
    linked: number;
    remaining: number;
};

/** Kartu ringkas satu pengeluaran (form, detail penerimaan). */
export function ExpenseCard({
    expense,
    receiptValue,
}: {
    expense: ExpenseSummary;
    receiptValue?: number;
}) {
    return (
        <div className="min-w-0 space-y-0.5 text-sm">
            <p className="font-medium break-words">{expense.description}</p>
            <p className="text-muted-foreground">
                {expense.cash} · {expense.category} · keluar{' '}
                {formatDate(expense.realized_on)}
            </p>
            <p className="text-muted-foreground">
                Realisasi {formatRupiah(expense.amount)} · sisa{' '}
                {formatRupiah(expense.remaining)}
                {receiptValue !== undefined &&
                    ` · nilai penerimaan ${formatRupiah(receiptValue)}`}
            </p>
        </div>
    );
}

/**
 * Pemilih pengeluaran Keuangan untuk penerimaan Pembelian (PRD-013 IV-13 §17.4): cari pengeluaran Direalisasi di kas
 * lembaga pemilik atau kas Yayasan. Nilai terpilih dikirim sebagai `expense_id` (input tersembunyi bila `name`).
 */
export function ExpensePicker({
    organizationId,
    value,
    onChange,
    name,
    error,
}: {
    organizationId: string;
    value: ExpenseSummary | null;
    onChange: (expense: ExpenseSummary | null) => void;
    name?: string;
    error?: string;
}) {
    const [open, setOpen] = useState(false);
    const [term, setTerm] = useState('');
    const [results, setResults] = useState<ExpenseSummary[] | null>(null);
    const [failed, setFailed] = useState(false);
    const address =
        open && organizationId
            ? `/sarpras/penerimaan/pengeluaran?lembaga=${encodeURIComponent(organizationId)}&q=${encodeURIComponent(term.trim())}`
            : null;

    useEffect(() => {
        if (address === null) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(address, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(String(response.status));
                    }

                    return response.json() as Promise<{
                        expenses: ExpenseSummary[];
                    }>;
                })
                .then((json) => {
                    setFailed(false);
                    setResults(json.expenses);
                })
                .catch((caught: unknown) => {
                    if (
                        !(caught instanceof DOMException) ||
                        caught.name !== 'AbortError'
                    ) {
                        setFailed(true);
                    }
                });
        }, 250);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [address]);

    return (
        <div className="space-y-2">
            {name && (
                <input type="hidden" name={name} value={value?.id ?? ''} />
            )}

            {value ? (
                <div className="flex items-start justify-between gap-3 rounded-lg border p-3">
                    <ExpenseCard expense={value} />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Hapus pilihan pengeluaran"
                        onClick={() => onChange(null)}
                    >
                        <X />
                    </Button>
                </div>
            ) : (
                !open && (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={!organizationId}
                        onClick={() => setOpen(true)}
                    >
                        <Search />
                        Pilih pengeluaran
                    </Button>
                )
            )}

            {open && !value && (
                <div className="space-y-2 rounded-lg border p-3">
                    <div className="flex gap-2">
                        <Input
                            value={term}
                            onChange={(event) => setTerm(event.target.value)}
                            placeholder="Cari uraian atau kategori"
                            aria-label="Cari pengeluaran"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setOpen(false)}
                        >
                            Tutup
                        </Button>
                    </div>
                    {failed ? (
                        <p className="text-sm text-destructive">
                            Gagal memuat pengeluaran. Coba lagi.
                        </p>
                    ) : results === null ? (
                        <p className="text-sm text-muted-foreground">Memuat…</p>
                    ) : results.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada pengeluaran yang direalisasi di kas
                            lembaga ini atau kas Yayasan.
                        </p>
                    ) : (
                        <ul className="max-h-72 divide-y overflow-y-auto">
                            {results.map((expense) => (
                                <li key={expense.id}>
                                    <button
                                        type="button"
                                        disabled={expense.remaining <= 0}
                                        onClick={() => {
                                            onChange(expense);
                                            setOpen(false);
                                        }}
                                        className="w-full px-1 py-2 text-left hover:bg-muted/50 disabled:opacity-50"
                                    >
                                        <ExpenseCard expense={expense} />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}

            {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
    );
}
