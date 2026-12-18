<?php

namespace Modules\Finance\Application\Import;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\Import\ImportCell;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Ledger\LedgerLock;
use Modules\Finance\Application\Payment\ManagePayments;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Fee\FeeKind;
use Modules\Finance\Domain\Invoice\InvoiceStatus;
use Modules\Finance\Domain\Payment\PaymentMethod;
use Modules\Finance\Domain\Payment\PaymentStatus;

/**
 * Impor pembayaran dari template (PRD-003 §22.1, FN-8a).
 *
 * Setiap baris diperiksa dengan aturan yang sama dengan Kasir (FN-3): siswa lembaga ini (aktif atau sudah keluar),
 * tanggal tidak di masa depan & paling lama 1 tahun lalu, bukan periode tutup buku (PB-4), jumlah tidak melebihi sisa
 * tagihan yang dituju (OD-FN-06, OD-FN-09), nomor referensi tidak dobel. Baris siswa yang sama **disimulasikan
 * berurutan** (tanggal bayar, lalu nomor baris) sehingga baris berikutnya memakai sisa tagihan sesudah baris
 * sebelumnya — urutan yang sama dipakai saat menyimpan.
 *
 * Pratinjau tidak menulis apa pun. Simpan memeriksa ulang lalu menyimpan semua baris dalam satu transaksi lewat
 * `ManagePayments::record` (jalur yang sama dengan Kasir: kuitansi bernomor, buku kas, jurnal, audit), hanya bila tidak
 * ada baris salah dan peringatan sudah dikonfirmasi (semua atau tidak).
 *
 * @phpstan-type RawRow array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}
 * @phpstan-type ResultRow array{line: int, identifier: string, student: string|null, class: string|null, date: string|null, amount: int|null, method: string|null, target: string|null, reference: string|null, allocations: list<string>, status: 'SIAP'|'PERINGATAN'|'SALAH', messages: list<string>}
 * @phpstan-type ImportResult array{rows: list<ResultRow>, ready: int, warnings: int, errors: int, total: int}
 * @phpstan-type Plan array{line: int, enrollment_id: string, amount: int, date: string, method: string, note: string|null, reference: string|null, invoice_ids: list<string>}
 * @phpstan-type OpenInvoice array{id: string, fee_type_id: string, period: string|null, description: string, remaining: int}
 */
final class PaymentImporter
{
    public const SOURCE_TEMPLATE = 'TEMPLATE';

    private const MONTHS = ['januari', 'februari', 'maret', 'april', 'mei', 'juni', 'juli', 'agustus', 'september', 'oktober', 'november', 'desember'];

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly ManagePayments $payments,
        private readonly LedgerLock $lock,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<RawRow>  $rows
     * @return ImportResult
     */
    public function preview(string $tenantId, string $organizationId, array $rows): array
    {
        return $this->check($tenantId, $organizationId, $rows)['result'];
    }

    /**
     * Simpan semua baris. Tidak menyimpan apa pun bila ada baris salah, peringatan belum dikonfirmasi, atau satu baris
     * gagal saat disimpan.
     *
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, import_id: string|null, failure: string|null}
     */
    public function save(string $tenantId, string $organizationId, array $rows, string $fileName, ?string $membershipId, bool $confirmWarnings): array
    {
        ['result' => $result, 'plans' => $plans] = $this->check($tenantId, $organizationId, $rows);

        if ($result['errors'] > 0 || $plans === []) {
            return ['result' => $result, 'import_id' => null, 'failure' => "Tidak ada yang disimpan: {$result['errors']} baris salah. Perbaiki file lalu unggah ulang."];
        }

        if ($result['warnings'] > 0 && ! $confirmWarnings) {
            return ['result' => $result, 'import_id' => null, 'failure' => "Ada {$result['warnings']} baris berperingatan. Periksa lalu centang konfirmasi sebelum menyimpan."];
        }

        $saved = $this->persist($tenantId, $organizationId, self::SOURCE_TEMPLATE, $plans, count($result['rows']), $result['total'], $fileName, $membershipId);

        return ['result' => $result, 'import_id' => $saved['import_id'], 'failure' => $saved['failure']];
    }

    /**
     * Simpan rencana pembayaran yang sudah diperiksa dalam satu transaksi: catatan impor, satu kuitansi per rencana lewat
     * jalur Kasir, dan audit. Dipakai impor template (FN-8a) dan impor mutasi (FN-8b). `$inside` dijalankan di transaksi
     * yang sama sesudah kuitansi tersimpan (mis. menyimpan pemetaan); bila gagal, semuanya dibatalkan.
     *
     * @param  list<Plan>  $plans
     * @param  (Closure(string): void)|null  $inside  menerima id impor
     * @return array{import_id: string|null, failure: string|null}
     */
    public function persist(string $tenantId, string $organizationId, string $source, array $plans, int $rowCount, int $total, string $fileName, ?string $membershipId, ?Closure $inside = null): array
    {
        $importId = (string) Str::uuid7();
        $line = 0;

        try {
            DB::transaction(function () use ($tenantId, $organizationId, $source, $plans, $rowCount, $total, $fileName, $membershipId, $importId, $inside, &$line): void {
                $now = now();

                DB::table('fn_payment_imports')->insert([
                    'id' => $importId,
                    'tenant_id' => $tenantId,
                    'organization_id' => $organizationId,
                    'source' => $source,
                    'file_name' => mb_substr($fileName, 0, 200),
                    'row_count' => max(1, $rowCount),
                    'payment_count' => count($plans),
                    'total_amount' => $total,
                    'imported_by_membership_id' => $membershipId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($plans as $plan) {
                    $line = $plan['line'];
                    $this->payments->record(
                        $tenantId,
                        $organizationId,
                        $plan['enrollment_id'],
                        $plan['amount'],
                        $plan['date'],
                        $plan['method'],
                        $plan['note'],
                        $plan['invoice_ids'],
                        $membershipId,
                        $plan['reference'],
                        $importId,
                    );
                }

                if ($inside !== null) {
                    $inside($importId);
                }

                $this->audit->record(
                    FinanceAuditAction::PAYMENTS_IMPORTED,
                    FinanceAuditAction::SUBJECT_PAYMENT_IMPORT,
                    $importId,
                    ['sumber' => $source, 'file' => mb_substr($fileName, 0, 200), 'baris' => count($plans), 'total' => $total],
                    organizationId: $organizationId,
                    tenantId: $tenantId,
                );
            });
        } catch (FinanceException $exception) {
            // Data berubah di antara pemeriksaan dan penyimpanan (mis. kasir mencatat bersamaan): semua dibatalkan.
            return ['import_id' => null, 'failure' => "Tidak ada yang disimpan: baris {$line} gagal — {$exception->getMessage()} Muat ulang halaman untuk memeriksa ulang file."];
        }

        return ['import_id' => $importId, 'failure' => null];
    }

    /**
     * Jenis biaya yayasan menurut kode (huruf besar).
     *
     * @return array<string, array{id: string, code: string, name: string, kind: string}>
     */
    public function feeTypes(string $tenantId): array
    {
        $feeTypes = [];

        foreach (DB::table('fn_fee_types')->where('tenant_id', $tenantId)->orderBy('code')->get(['id', 'code', 'name', 'kind']) as $type) {
            $feeTypes[mb_strtoupper((string) $type->code)] = ['id' => (string) $type->id, 'code' => (string) $type->code, 'name' => (string) $type->name, 'kind' => (string) $type->kind];
        }

        return $feeTypes;
    }

    /**
     * Baris dari sumber lain (file mutasi, FN-8b) yang siswanya sudah diketahui: tanggal diperiksa dengan aturan yang
     * sama dengan template (tidak di masa depan, paling lama 1 tahun lalu, bukan periode tutup buku).
     *
     * @param  array{enrollment_id: string, name: string, class: string|null, active: bool}  $student
     * @param  array{id: string, code: string, name: string, kind: string}|null  $feeType
     */
    public function externalLine(string $tenantId, int $line, ?string $date, int $amount, string $method, ?array $feeType, string $reference, ?string $note, array $student): PaymentImportLine
    {
        $today = BusinessClock::todayString();
        $earliest = (CarbonImmutable::createFromFormat('!Y-m-d', $today) ?: CarbonImmutable::today())->subYear()->toDateString();
        $errors = [];

        if ($date === null) {
            $errors[] = 'Tanggal transaksi tidak terbaca.';
        } elseif ($date > $today || $date < $earliest) {
            $errors[] = 'Tanggal bayar tidak boleh di masa depan atau lebih dari 1 tahun lalu.';
            $date = null;
        } elseif ($this->lock->isLocked($tenantId, $date)) {
            $errors[] = 'Tanggal '.$date.' sudah masuk periode tutup buku. Minta pengelola pembukuan Yayasan membuka kuncinya, atau catat lewat Kasir.';
        }

        $importLine = new PaymentImportLine(
            line: $line,
            identifier: '',
            numeric: false,
            date: $date,
            amount: $amount > 0 && $amount <= ManagePayments::MAX_AMOUNT ? $amount : null,
            method: $method,
            feeType: $feeType,
            month: null,
            target: $feeType['name'] ?? null,
            reference: mb_substr($reference, 0, ManagePayments::REFERENCE_MAX_LENGTH),
            note: $note === null ? null : mb_substr($note, 0, ManagePayments::NOTE_MAX_LENGTH),
            errors: $errors,
        );
        $importLine->student = $student;

        if ($importLine->amount === null) {
            $importLine->errors[] = 'Jumlah di luar batas Rp 1 – Rp 1.000.000.000.';
        }

        return $importLine;
    }

    /**
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, plans: list<Plan>}
     */
    private function check(string $tenantId, string $organizationId, array $rows): array
    {
        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
        $earliest = $today->subYear();
        $feeTypes = $this->feeTypes($tenantId);

        // 1. Baca isi tiap baris.
        /** @var list<PaymentImportLine> $lines */
        $lines = [];

        foreach ($rows as $row) {
            $lines[] = $this->parse($tenantId, $row, $feeTypes, $today, $earliest);
        }

        return $this->evaluate($tenantId, $organizationId, $lines);
    }

    /**
     * Periksa baris yang sudah dibaca: cari siswa (bila belum diketahui), nomor referensi, kemungkinan dobel, lalu
     * simulasikan alokasi ke tagihan terbuka. Isi tiap baris (pesan salah/peringatan, alokasi) ikut diperbarui.
     *
     * @param  list<PaymentImportLine>  $lines
     * @return array{result: ImportResult, plans: list<Plan>}
     */
    public function evaluate(string $tenantId, string $organizationId, array $lines): array
    {
        // 2. Cari siswa sekaligus.
        $identifiers = [];

        foreach ($lines as $line) {
            if ($line->student === null && $line->identifier !== '') {
                $identifiers[] = $line->identifier;
            }
        }

        $students = $this->students->findByIdentifiers($tenantId, $organizationId, $identifiers);

        foreach ($lines as $line) {
            if ($line->student !== null || $line->identifier === '') {
                continue;
            }

            $matches = $students[$line->identifier] ?? [];

            if ($matches === []) {
                $line->errors[] = "Siswa dengan NIS/NISN {$line->identifier} tidak ditemukan di lembaga ini."
                    .($line->numeric ? ' Sel ini berupa angka di Excel; angka 0 di depan bisa hilang — ubah kolom menjadi Teks lalu ketik ulang.' : '');
            } elseif (count($matches) > 1) {
                $line->errors[] = "NIS/NISN {$line->identifier} dipakai ".count($matches).' siswa di lembaga ini. Pakai NISN, atau catat lewat Kasir.';
            } else {
                $match = $matches[0];
                $line->student = ['enrollment_id' => $match['enrollment_id'], 'name' => $match['name'], 'class' => $match['class'], 'active' => $match['active']];

                if (! $match['active']) {
                    $line->warnings[] = 'Siswa sudah keluar dari lembaga ini.';
                }
            }
        }

        // 3. Nomor referensi: dobel di file atau sudah dipakai pembayaran sah lembaga ini.
        $references = [];

        foreach ($lines as $line) {
            if ($line->reference === null) {
                continue;
            }

            if (isset($references[$line->reference])) {
                $line->errors[] = "Nomor referensi {$line->reference} sama dengan baris {$references[$line->reference]}.";
            } else {
                $references[$line->reference] = $line->line;
            }
        }

        $taken = [];

        if ($references !== []) {
            foreach (DB::table('fn_payments')
                ->where('organization_id', $organizationId)
                ->where('status', PaymentStatus::Valid->value)
                ->whereIn('reference_no', array_map('strval', array_keys($references)))
                ->pluck('reference_no') as $reference) {
                $taken[(string) $reference] = true;
            }
        }

        foreach ($lines as $line) {
            if ($line->reference !== null && isset($taken[$line->reference])) {
                $line->errors[] = "Nomor referensi {$line->reference} sudah pernah dicatat (pembayaran ini sudah ada).";
            }
        }

        // 4. Kemungkinan dobel: pembayaran sah siswa yang sama, tanggal & jumlah sama — di database atau di file.
        $enrollmentIds = [];

        foreach ($lines as $line) {
            if ($line->student !== null) {
                $enrollmentIds[$line->student['enrollment_id']] = true;
            }
        }

        $enrollmentIds = array_map('strval', array_keys($enrollmentIds));
        $existing = [];

        foreach (array_chunk($enrollmentIds, 500) as $chunk) {
            foreach (DB::table('fn_payments')->whereIn('enrollment_id', $chunk)->where('status', PaymentStatus::Valid->value)->get(['enrollment_id', 'paid_on', 'amount', 'receipt_number']) as $payment) {
                $existing[$payment->enrollment_id.'|'.substr((string) $payment->paid_on, 0, 10).'|'.$payment->amount] = (string) $payment->receipt_number;
            }
        }

        $seen = [];

        foreach ($lines as $line) {
            // Baris yang sudah salah tidak akan disimpan, jadi tidak ikut dibandingkan.
            if (! $line->usable()) {
                continue;
            }

            $key = $line->student['enrollment_id'].'|'.$line->date.'|'.$line->amount;

            if (isset($existing[$key])) {
                $line->warnings[] = "Mungkin dobel: sudah ada kuitansi {$existing[$key]} dengan tanggal & jumlah yang sama.";
            }

            if (isset($seen[$key])) {
                $line->warnings[] = "Mungkin dobel: tanggal & jumlah sama dengan baris {$seen[$key]}.";
            } else {
                $seen[$key] = $line->line;
            }
        }

        // 5. Simulasikan alokasi ke tagihan terbuka, urut tanggal lalu baris (sama dengan saat disimpan).
        $open = $this->openInvoices($tenantId, $organizationId, $enrollmentIds);
        // Sisa tiap tagihan selama simulasi: id tagihan → rupiah.
        $remaining = [];

        foreach ($open as $invoices) {
            foreach ($invoices as $invoice) {
                $remaining[$invoice['id']] = $invoice['remaining'];
            }
        }

        $ordered = $lines;
        usort($ordered, fn (PaymentImportLine $a, PaymentImportLine $b): int => [$a->date ?? '', $a->line] <=> [$b->date ?? '', $b->line]);
        $plans = [];

        foreach ($ordered as $line) {
            if (! $line->usable()) {
                continue;
            }

            $enrollmentId = $line->student['enrollment_id'];
            $candidates = [];

            foreach ($open[$enrollmentId] ?? [] as $invoice) {
                if (($remaining[$invoice['id']] ?? 0) > 0
                    && ($line->feeType === null || $invoice['fee_type_id'] === $line->feeType['id'])
                    && ($line->month === null || $invoice['period'] === $line->month)) {
                    $candidates[] = $invoice;
                }
            }

            if ($candidates === []) {
                $line->errors[] = $line->target === null
                    ? 'Siswa ini tidak punya tagihan yang belum lunas.'
                    : "Tidak ada tagihan {$line->target} yang belum lunas untuk siswa ini.";

                continue;
            }

            $outstanding = 0;

            foreach ($candidates as $invoice) {
                $outstanding += $remaining[$invoice['id']] ?? 0;
            }

            if ($line->amount > $outstanding) {
                $line->errors[] = 'Jumlah melebihi sisa tagihan'.($line->target === null ? '' : " {$line->target}").' ('.Rupiah::format($outstanding).'). Kelebihan bayar tidak diterima.';

                continue;
            }

            $left = $line->amount;
            $invoiceIds = [];

            foreach ($candidates as $invoice) {
                // Hanya tagihan yang masih terbuka pada urutan ini (tagihan yang dilunasi baris sebelumnya tidak dikirim).
                $invoiceIds[] = $invoice['id'];

                if ($left === 0) {
                    continue;
                }

                $before = $remaining[$invoice['id']] ?? 0;
                $portion = min($before, $left);
                $left -= $portion;
                $remaining[$invoice['id']] = $before - $portion;
                $line->allocations[] = $invoice['description'].($portion < $before ? ' (sebagian '.Rupiah::format($portion).')' : '');
            }

            $plans[] = [
                'line' => $line->line,
                'enrollment_id' => $enrollmentId,
                'amount' => $line->amount,
                'date' => $line->date,
                'method' => $line->method,
                'note' => $line->note,
                'reference' => $line->reference,
                'invoice_ids' => $invoiceIds,
            ];
        }

        // 6. Susun hasil (urut nomor baris).
        $result = ['rows' => [], 'ready' => 0, 'warnings' => 0, 'errors' => 0, 'total' => 0];
        $readyLines = [];

        foreach ($plans as $plan) {
            $readyLines[$plan['line']] = true;
        }

        foreach ($lines as $line) {
            $status = $line->errors !== [] || ! isset($readyLines[$line->line]) ? 'SALAH' : ($line->warnings !== [] ? 'PERINGATAN' : 'SIAP');
            $messages = $status === 'SALAH' ? $line->errors : $line->warnings;

            if ($status === 'SALAH' && $messages === []) {
                $messages = ['Baris ini tidak bisa diproses.'];
            }

            $result['rows'][] = [
                'line' => $line->line,
                'identifier' => $line->identifier,
                'student' => $line->student['name'] ?? null,
                'class' => $line->student['class'] ?? null,
                'date' => $line->date,
                'amount' => $line->amount,
                'method' => $line->method === null ? null : (PaymentMethod::tryFrom($line->method)?->label() ?? $line->method),
                'target' => $line->target,
                'reference' => $line->reference,
                'allocations' => $line->allocations,
                'status' => $status,
                'messages' => $messages,
            ];

            if ($status === 'SALAH') {
                $result['errors']++;
            } else {
                $result['ready']++;
                $result['total'] += (int) $line->amount;
                $result['warnings'] += $status === 'PERINGATAN' ? 1 : 0;
            }
        }

        usort($plans, fn (array $a, array $b): int => [$a['date'], $a['line']] <=> [$b['date'], $b['line']]);

        return ['result' => $result, 'plans' => $plans];
    }

    /**
     * Isi satu baris (tanpa pencarian siswa & tagihan).
     *
     * @param  RawRow  $row
     * @param  array<string, array{id: string, code: string, name: string, kind: string}>  $feeTypes
     */
    private function parse(string $tenantId, array $row, array $feeTypes, CarbonImmutable $today, CarbonImmutable $earliest): PaymentImportLine
    {
        $raw = fn (string $key): bool|DateTimeImmutable|float|int|string|null => $row['values'][$key] ?? null;
        $text = fn (string $key): ?string => ImportCell::text($raw($key));
        $errors = [];

        // Nomor induk disimpan Akademik dalam huruf besar; NISN hanya angka. Spasi dibuang.
        $identifier = mb_strtoupper((string) preg_replace('/\s+/u', '', (string) $text(PaymentImportColumns::STUDENT)));

        if ($identifier === '') {
            $errors[] = 'NIS atau NISN wajib diisi.';
        }

        $date = null;
        $dateRaw = ImportCell::date($raw(PaymentImportColumns::DATE));

        if ($dateRaw === null) {
            $errors[] = 'Tanggal bayar wajib diisi.';
        } elseif ($dateRaw === false) {
            $errors[] = 'Tanggal bayar tidak dikenali. Pakai YYYY-MM-DD atau DD/MM/YYYY.';
        } elseif ($dateRaw > $today->toDateString() || $dateRaw < $earliest->toDateString()) {
            $errors[] = 'Tanggal bayar tidak boleh di masa depan atau lebih dari 1 tahun lalu.';
        } else {
            $date = $dateRaw;
        }

        $amount = self::amount($raw(PaymentImportColumns::AMOUNT));

        if (is_string($amount)) {
            $errors[] = $amount;
            $amount = null;
        }

        $method = match (mb_strtolower((string) $text(PaymentImportColumns::METHOD))) {
            'tunai', 'cash' => PaymentMethod::Cash->value,
            'transfer', 'transfer bank', 'tf' => PaymentMethod::Transfer->value,
            default => null,
        };

        if ($method === null) {
            $errors[] = 'Cara bayar harus TUNAI atau TRANSFER.';
        }

        $feeType = null;
        $code = mb_strtoupper((string) $text(PaymentImportColumns::FEE_TYPE));

        if ($code !== '') {
            $feeType = $feeTypes[$code] ?? null;

            if ($feeType === null) {
                $errors[] = "Kode jenis biaya {$code} tidak dikenal.";
            }
        }

        $month = null;
        $monthRaw = $raw(PaymentImportColumns::MONTH);

        if (! ImportCell::isEmpty($monthRaw)) {
            $month = self::month($monthRaw);

            if ($month === null) {
                $errors[] = 'Bulan tidak dikenali. Pakai YYYY-MM atau nama bulan + tahun, mis. "Agustus 2026".';
            } elseif ($code === '') {
                $errors[] = 'Kolom bulan hanya bisa dipakai bersama kode jenis biaya.';
                $month = null;
            } elseif ($feeType !== null && $feeType['kind'] !== FeeKind::Monthly->value) {
                $errors[] = "{$feeType['name']} bukan jenis biaya bulanan; kosongkan kolom bulan.";
                $month = null;
            }
        }

        $reference = null;

        try {
            $reference = ManagePayments::reference($text(PaymentImportColumns::REFERENCE));
        } catch (FinanceException $exception) {
            $errors[] = $exception->getMessage();
        }

        $note = $text(PaymentImportColumns::NOTE);
        $note = $note === null ? null : trim((string) preg_replace('/\s+/u', ' ', $note));

        if ($note !== null && mb_strlen($note) > ManagePayments::NOTE_MAX_LENGTH) {
            $errors[] = 'Catatan maksimal '.ManagePayments::NOTE_MAX_LENGTH.' karakter.';
        }

        if ($date !== null && $this->lock->isLocked($tenantId, $date)) {
            $errors[] = 'Tanggal '.$date.' sudah masuk periode tutup buku. Minta pengelola pembukuan Yayasan membuka kuncinya, atau catat dengan tanggal sesudahnya lewat Kasir.';
        }

        return new PaymentImportLine(
            line: $row['line'],
            identifier: $identifier,
            // Sel angka Excel: angka 0 di depan NISN bisa hilang, jadi pesan "tidak ditemukan" diberi petunjuk.
            numeric: ImportCell::isNumber($raw(PaymentImportColumns::STUDENT)),
            date: $date,
            amount: $amount,
            method: $method,
            feeType: $feeType,
            month: $month,
            target: $feeType === null ? null : $feeType['name'].($month === null ? '' : ' — '.self::monthLabel($month)),
            reference: $reference,
            note: $note === '' ? null : $note,
            errors: $errors,
        );
    }

    /**
     * Tagihan terbuka per pendaftaran, urut sama dengan `ManagePayments::record` (jatuh tempo terlama dulu).
     *
     * @param  list<string>  $enrollmentIds
     * @return array<string, list<OpenInvoice>>
     */
    private function openInvoices(string $tenantId, string $organizationId, array $enrollmentIds): array
    {
        $result = [];

        foreach (array_chunk($enrollmentIds, 500) as $chunk) {
            foreach (DB::table('fn_invoices')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $organizationId)
                ->whereIn('enrollment_id', $chunk)
                ->where('status', InvoiceStatus::Open->value)
                ->orderBy('due_date')
                ->orderByRaw('period NULLS LAST')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['id', 'enrollment_id', 'fee_type_id', 'period', 'description', 'amount', 'paid_amount']) as $invoice) {
                $result[(string) $invoice->enrollment_id][] = [
                    'id' => (string) $invoice->id,
                    'fee_type_id' => (string) $invoice->fee_type_id,
                    'period' => $invoice->period === null ? null : substr((string) $invoice->period, 0, 10),
                    'description' => (string) $invoice->description,
                    'remaining' => (int) $invoice->amount - (int) $invoice->paid_amount,
                ];
            }
        }

        return $result;
    }

    /**
     * Jumlah rupiah bulat dari sel: angka Excel bulat, atau teks "150.000" / "Rp 150000" / "150000,00". Salah → pesan.
     */
    private static function amount(bool|DateTimeImmutable|float|int|string|null $raw): int|string
    {
        if (ImportCell::isEmpty($raw)) {
            return 'Jumlah wajib diisi.';
        }

        if (is_float($raw)) {
            if (floor($raw) !== $raw) {
                return 'Jumlah harus rupiah bulat (tanpa sen).';
            }

            $raw = (int) $raw;
        }

        $value = is_int($raw) ? $raw : (string) preg_replace('/[.,]00$/', '', (string) ImportCell::text($raw));

        try {
            return Rupiah::parse($value, 'amount', 'jumlah', 1, ManagePayments::MAX_AMOUNT);
        } catch (FinanceException $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * Bulan tagihan → tanggal 1 bulan itu (Y-m-d), atau null bila tidak dikenali.
     */
    private static function month(bool|DateTimeImmutable|float|int|string|null $raw): ?string
    {
        if ($raw instanceof DateTimeImmutable) {
            return $raw->format('Y-m').'-01';
        }

        $text = mb_strtolower(trim((string) ImportCell::text($raw)));

        if (preg_match('/^(\d{4})-(\d{1,2})(-\d{1,2})?$/', $text, $parts) === 1) {
            [$year, $month] = [(int) $parts[1], (int) $parts[2]];
        } elseif (preg_match('/^(\d{1,2})\/(\d{4})$/', $text, $parts) === 1) {
            [$year, $month] = [(int) $parts[2], (int) $parts[1]];
        } elseif (preg_match('/^([a-z]+)\s+(\d{4})$/u', $text, $parts) === 1 && in_array($parts[1], self::MONTHS, true)) {
            [$year, $month] = [(int) $parts[2], (int) array_search($parts[1], self::MONTHS, true) + 1];
        } else {
            return null;
        }

        return $month >= 1 && $month <= 12 && $year >= 2000 ? sprintf('%04d-%02d-01', $year, $month) : null;
    }

    private static function monthLabel(string $period): string
    {
        return ucfirst(self::MONTHS[(int) substr($period, 5, 2) - 1]).' '.substr($period, 0, 4);
    }
}
