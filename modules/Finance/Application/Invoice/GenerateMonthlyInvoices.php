<?php

namespace Modules\Finance\Application\Invoice;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Contracts\DormitoryResidents;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Fee\AudienceInvoices;
use Modules\Finance\Application\Fee\Cohort;
use Modules\Finance\Application\Ledger\LedgerDate;
use Modules\Finance\Application\Ledger\LedgerLock;
use Modules\Finance\Application\Notification\FinanceNotifications;
use Modules\Finance\Contracts\FeeAudience;
use Modules\Finance\Contracts\FeeAudiences;
use Modules\Finance\Contracts\FeeRejected;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Fee\FeeKind;
use Modules\Finance\Domain\Fee\FeeType;
use Modules\Finance\Domain\Invoice\InvoiceStatus;

/**
 * Buat tagihan bulanan (mis. SPP) untuk satu lembaga × tahun ajaran × jenis biaya × rentang bulan
 * (PRD-003 §4, FN-2a). Hak akses (finance.invoices.manage di lembaga itu) dicek pemanggil.
 *
 * Aturan [ASUMSI disetujui 2026-10-29, rincian FN-2a]:
 * - siswa = pendaftaran di lembaga yang aktif pada sebagian bulan itu (siswa masuk di tengah tahun
 *   ditagih mulai bulan masuknya; yang sudah keluar tidak ditagih bulan sesudahnya);
 * - tarif = tarif tingkat kelas siswa di tahun ajaran itu, bila tidak ada tarif "semua tingkat"; siswa
 *   tanpa tarif dilewati dan disebut di ringkasan;
 * - potongan siswa (FN-1b) disalin (InvoicePricing): persen dibulatkan ke bawah ke rupiah, nominal maks. sebesar tarif;
 *   tagihan yang menjadi Rp 0 langsung Lunas;
 * - jatuh tempo = tanggal aturan `finance.due_day` di bulan itu;
 * - aman diulang: tagihan yang sudah ada (belum batal) untuk siswa × jenis × bulan yang sama dilewati;
 * - jenis biaya "Hanya penghuni asrama" (FN-6, PRD-003 §20): hanya santri yang tinggal minimal satu hari di asrama
 *   (milik lembaga ini atau induknya) pada bulan itu; yang tidak tinggal dilewati dan dihitung di ringkasan;
 * - jenis biaya khusus peserta (PRD-014 §6.2): hanya peserta minimal satu hari di bulan itu menurut modul usahanya;
 *   hak mitranya disalin ke tagihan (`partner_amount`) dan modul usaha merekam mitranya di transaksi yang sama.
 *
 * @phpstan-type Summary array{type: string, months: list<string>, students: int, created: int, existing: int, free: int, total: int, dormitory_only: bool, not_resident: int, audience: string|null, not_participant: int, missing: list<array{name: string, class: string|null}>, missing_count: int}
 */
final class GenerateMonthlyInvoices
{
    /** Paling banyak sekian nama siswa tanpa tarif yang disebut satu per satu. */
    public const MISSING_LISTED = 20;

    private const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function __construct(
        private readonly AcademicYears $years,
        private readonly EnrolledStudents $students,
        private readonly DueDaySetting $dueDay,
        private readonly AuditLogger $audit,
        private readonly LedgerLock $lock,
        private readonly DormitoryResidents $residents,
        private readonly CohortResolver $cohorts,
        private readonly InvoiceScopes $scopes,
        private readonly FeeAudiences $audiences,
        private readonly AudienceInvoices $audienceInvoices,
        private readonly FinanceNotifications $notifications,
    ) {}

    /**
     * Pilihan bulan tahun ajaran: [Y-m => "Juli 2026"].
     *
     * @return list<array{value: string, label: string}>
     */
    public static function monthOptions(string $start, string $end): array
    {
        $month = CarbonImmutable::parse($start)->startOfMonth();
        $last = CarbonImmutable::parse($end)->startOfMonth();
        $options = [];

        while ($month <= $last) {
            $options[] = ['value' => $month->format('Y-m'), 'label' => self::monthLabel($month)];
            $month = $month->addMonth();
        }

        return $options;
    }

    public static function monthLabel(CarbonImmutable $month): string
    {
        return self::MONTHS[$month->month].' '.$month->year;
    }

    /**
     * Pratinjau tanpa menyimpan apa pun.
     *
     * @return Summary
     *
     * @throws FinanceException
     */
    public function plan(string $tenantId, string $organizationId, string $yearId, string $typeId, string $from, string $to): array
    {
        return $this->build($tenantId, $organizationId, $yearId, $typeId, $from, $to)['summary'];
    }

    /**
     * @return Summary
     *
     * @throws FinanceException
     */
    public function generate(string $tenantId, string $organizationId, string $yearId, string $typeId, string $from, string $to, ?string $membershipId): array
    {
        return DB::transaction(function () use ($tenantId, $organizationId, $yearId, $typeId, $from, $to, $membershipId): array {
            // Dua petugas membuat tagihan yang sama bersamaan: yang kedua menunggu lalu melewati yang sudah ada.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["finance-invoices:{$organizationId}:{$yearId}:{$typeId}"]);

            $built = $this->build($tenantId, $organizationId, $yearId, $typeId, $from, $to);
            $now = now();
            $ids = [];
            $issued = [];

            foreach (array_chunk($built['rows'], 500) as $chunk) {
                $rows = [];

                foreach ($chunk as $row) {
                    $ids[] = $id = (string) Str::uuid7();
                    $issued[] = ['id' => $id, 'enrollment_id' => $row['enrollment_id'], 'period' => $row['period'], 'base_amount' => $row['base_amount'], 'partner_amount' => $row['partner_amount']];
                    $rows[] = $row + [
                        'id' => $id,
                        'tenant_id' => $tenantId,
                        'organization_id' => $organizationId,
                        'academic_year_id' => $yearId,
                        'fee_type_id' => $typeId,
                        'paid_amount' => 0,
                        'created_by_membership_id' => $membershipId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                DB::table('fn_invoices')->insert($rows);
            }

            // Sekolah/kelas & asrama/kamar santri saat tagihan terbit (FN-10b, §25.4).
            $this->scopes->record($tenantId, $ids);

            if ($issued !== []) {
                $built['audience']?->issued($tenantId, $organizationId, $issued);
                // Rp 0 karena potongan penuh langsung lunas: hak mitranya tetap ada (OD-LD-04).
                $this->audienceInvoices->changed($tenantId, $built['audience'] === null ? [] : array_values(array_filter($ids, fn (int $index): bool => $built['rows'][$index]['amount'] === 0, ARRAY_FILTER_USE_KEY)));
            }

            $this->notifications->invoicesIssued($tenantId, $ids, $membershipId);
            $summary = $built['summary'];

            if ($summary['created'] > 0) {
                $this->audit->record(
                    FinanceAuditAction::INVOICES_GENERATED,
                    FinanceAuditAction::SUBJECT_FEE_TYPE,
                    $typeId,
                    [
                        'jenis_biaya' => $built['type_code'],
                        'lembaga' => $built['organization_code'],
                        'tahun_ajaran' => $built['year_name'],
                        'bulan' => [$from, $to],
                        'jumlah' => $summary['created'],
                        'total' => $summary['total'],
                    ],
                    organizationId: $organizationId,
                    tenantId: $tenantId,
                );
            }

            return $summary;
        });
    }

    /**
     * @return array{summary: Summary, rows: list<array{enrollment_id: string, period: string, description: string, grade: int|null, cohort: int|null, cohort_school_organization_id: string|null, base_amount: int, discount_amount: int, discount_label: string|null, amount: int, partner_amount: int, due_date: string, status: string}>, audience: FeeAudience|null, type_code: string, organization_code: string, year_name: string}
     *
     * @throws FinanceException
     */
    private function build(string $tenantId, string $organizationId, string $yearId, string $typeId, string $from, string $to): array
    {
        $type = Str::isUuid($typeId) ? FeeType::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($typeId)->first() : null;

        if (! $type instanceof FeeType || $type->kind !== FeeKind::Monthly || ! $type->is_active) {
            throw FinanceException::make('fee_type_id', 'Pilih jenis biaya bulanan yang aktif.');
        }

        $audience = $this->audiences->find($type->audience);

        if ($type->audience !== null && $audience === null) {
            throw FinanceException::make('fee_type_id', "{$type->name} belum bisa ditagih: modul pengelola pesertanya tidak aktif.");
        }

        $organization = Organization::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($organizationId)->first();

        if (! $organization instanceof Organization) {
            throw FinanceException::make('organization_id', 'Pilih lembaga.');
        }

        $year = null;

        foreach ($this->years->forOrganization($tenantId, $organizationId) as $candidate) {
            if ($candidate['id'] === $yearId) {
                $year = $candidate;
            }
        }

        if ($year === null) {
            throw FinanceException::make('academic_year_id', 'Pilih tahun ajaran dari kalender akademik lembaga ini.');
        }

        $months = $this->months($year['start_date'], $year['end_date'], $from, $to);
        $lockedThrough = $this->lock->lockedThrough($tenantId);

        // Tagihan bulanan masuk jurnal di tanggal 1 bulannya: bulan yang sudah ditutup buku tidak bisa ditagih lagi.
        if ($lockedThrough !== null && $months[0]->toDateString() <= $lockedThrough) {
            throw FinanceException::make('from', sprintf(
                '%s sudah ditutup buku (terkunci sampai %s). Mulai dari %s, atau minta pengelola pembukuan Yayasan membuka kuncinya.',
                self::monthLabel($months[0]),
                LedgerDate::long($lockedThrough),
                self::monthLabel(CarbonImmutable::parse($lockedThrough)->addDay()),
            ));
        }
        $pricing = InvoicePricing::load($typeId, $organizationId, $yearId);
        $existing = $this->existing($typeId, $organizationId, $yearId);
        $dueDay = $this->dueDay->for($tenantId, $organizationId);

        $rows = [];
        $students = [];
        $missing = [];
        /** @var array<string, CohortOfStudent> $cohorts angkatan tarif (FN-10a), dihitung sekali per pendaftaran */
        $cohorts = [];
        $existingCount = 0;
        $notResident = 0;
        $notParticipant = 0;
        $free = 0;
        $total = 0;

        foreach ($months as $month) {
            $windowStart = max($month->toDateString(), $year['start_date']);
            $windowEnd = min($month->endOfMonth()->toDateString(), $year['end_date']);
            $period = $month->toDateString();
            $active = $this->students->activeBetween($tenantId, $organizationId, $yearId, $windowStart, $windowEnd);
            // Biaya asrama: santri yang tinggal minimal satu hari di asrama pada bulan itu.
            $residents = $type->dormitory_only
                ? array_flip($this->residents->residentsDuring($tenantId, $organizationId, array_column($active, 'membership_id'), $windowStart, $windowEnd))
                : null;

            // Khusus peserta usaha mitra (mis. laundry): peserta minimal satu hari di bulan itu.
            $participants = $audience === null
                ? null
                : array_flip($audience->participantsDuring($tenantId, $organizationId, array_column($active, 'enrollment_id'), $windowStart, $windowEnd));

            if ($pricing->byCohort()) {
                $unknown = array_values(array_diff(array_column($active, 'enrollment_id'), array_keys($cohorts)));
                $cohorts += $this->cohorts->resolve($tenantId, $organizationId, $unknown);
            }

            foreach ($active as $student) {
                $students[$student['enrollment_id']] = true;

                if ($residents !== null && ! isset($residents[$student['membership_id']])) {
                    $notResident++;

                    continue;
                }

                if ($participants !== null && ! isset($participants[$student['enrollment_id']])) {
                    $notParticipant++;

                    continue;
                }

                if (isset($existing[$student['enrollment_id']][$period])) {
                    $existingCount++;

                    continue;
                }

                $of = $pricing->byCohort() ? ($cohorts[$student['enrollment_id']] ?? null) : null;
                $cohort = $of?->cohort;
                $school = $cohort === null ? null : $of->schoolId;
                $price = $pricing->price($student['enrollment_id'], $student['grade'], $period, $cohort, $school);

                if ($price === null) {
                    $missing[$student['enrollment_id']] = ['name' => $student['name'], 'class' => self::missingNote($pricing, $cohort, $student['class'], $of?->schoolCode)];

                    continue;
                }

                $amount = $price['amount'];

                if ($amount === 0) {
                    $free++;
                }

                $total += $amount;
                $rows[] = [
                    'enrollment_id' => $student['enrollment_id'],
                    'period' => $period,
                    'description' => "{$type->name} — ".self::monthLabel($month),
                    'grade' => $student['grade'],
                    'cohort' => $cohort,
                    'cohort_school_organization_id' => $school,
                    'base_amount' => $price['base_amount'],
                    'discount_amount' => $price['discount_amount'],
                    'discount_label' => $price['discount_label'],
                    'amount' => $amount,
                    // Potongan ditanggung pesantren: hak mitra dihitung dari tarif penuh (OD-LD-04).
                    'partner_amount' => $audience === null ? 0 : $this->partnerAmount($audience, $tenantId, $organizationId, $yearId, $price['base_amount']),
                    'due_date' => $month->setDay($dueDay)->toDateString(),
                    'status' => $amount === 0 ? InvoiceStatus::Paid->value : InvoiceStatus::Open->value,
                ];
            }
        }

        return [
            'summary' => [
                'type' => $type->name,
                'months' => array_map(fn (CarbonImmutable $month): string => self::monthLabel($month), $months),
                'students' => count($students),
                'created' => count($rows),
                'existing' => $existingCount,
                'free' => $free,
                'total' => $total,
                'dormitory_only' => $type->dormitory_only,
                'not_resident' => $notResident,
                'audience' => $audience?->label(),
                'not_participant' => $notParticipant,
                'missing' => array_slice(array_values($missing), 0, self::MISSING_LISTED),
                'missing_count' => count($missing),
            ],
            'rows' => $rows,
            'audience' => $audience,
            'type_code' => $type->code,
            'organization_code' => $organization->code,
            'year_name' => $year['name'],
        ];
    }

    /**
     * @throws FinanceException
     */
    private function partnerAmount(FeeAudience $audience, string $tenantId, string $organizationId, string $yearId, int $base): int
    {
        try {
            return $audience->partnerAmount($tenantId, $organizationId, $yearId, $base);
        } catch (FeeRejected $exception) {
            throw FinanceException::make('fee_type_id', $exception->getMessage());
        }
    }

    /**
     * Keterangan santri tanpa tarif di pratinjau: kelasnya, atau angkatannya bila jenis biaya bertarif angkatan.
     */
    public static function missingNote(InvoicePricing $pricing, ?int $cohort, ?string $class, ?string $schoolCode = null): ?string
    {
        if (! $pricing->byCohort()) {
            return $class;
        }

        // FN-11 (§26.3): sebut sekolahnya, karena tarif sekolah itu & tarif semua sekolah sama-sama kosong.
        return $cohort === null
            ? 'angkatan tidak bisa dihitung (kalender lembaga kosong)'
            : 'angkatan '.Cohort::label($cohort).($schoolCode === null || $schoolCode === '' ? '' : " · {$schoolCode}").' belum bertarif';
    }

    /**
     * Bulan yang diminta, dipotong ke rentang tahun ajaran.
     *
     * @return list<CarbonImmutable> tanggal 1 tiap bulan
     *
     * @throws FinanceException
     */
    private function months(string $yearStart, string $yearEnd, string $from, string $to): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $from) !== 1 || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $to) !== 1 || $from > $to) {
            throw FinanceException::make('from', 'Pilih bulan awal dan akhir (bulan akhir tidak boleh sebelum bulan awal).');
        }

        $allowed = array_column(self::monthOptions($yearStart, $yearEnd), 'value');

        if (! in_array($from, $allowed, true) || ! in_array($to, $allowed, true)) {
            throw FinanceException::make('from', 'Bulan harus di dalam tahun ajaran.');
        }

        $months = [];
        $month = CarbonImmutable::createFromFormat('!Y-m', $from, BusinessClock::timezone()) ?? BusinessClock::today()->startOfMonth();

        while ($month->format('Y-m') <= $to) {
            $months[] = $month;
            $month = $month->addMonth();
        }

        return $months;
    }

    /**
     * Tagihan yang sudah ada (belum batal): pendaftaran → [periode => true].
     *
     * @return array<string, array<string, true>>
     */
    private function existing(string $typeId, string $organizationId, string $yearId): array
    {
        $existing = [];

        foreach (DB::table('fn_invoices')
            ->where('fee_type_id', $typeId)
            ->where('organization_id', $organizationId)
            ->where('academic_year_id', $yearId)
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->whereNotNull('period')
            ->get(['enrollment_id', 'period']) as $invoice) {
            $existing[(string) $invoice->enrollment_id][substr((string) $invoice->period, 0, 10)] = true;
        }

        return $existing;
    }
}
