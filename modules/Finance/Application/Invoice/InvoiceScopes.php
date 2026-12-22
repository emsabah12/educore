<?php

namespace Modules\Finance\Application\Invoice;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Contracts\DormitoryResidents;
use stdClass;

/**
 * Lingkup tagihan (PRD-003 §25.4, FN-10b, OD-FN-25): sekolah/kelas dan asrama/gedung/kamar santri pada **tanggal
 * acuan** tagihan, direkam sekali saat tagihan terbit.
 *
 * Tanggal acuan [OWNER 2026-12-22]:
 * - tagihan bulanan: tanggal 1 bulan itu, atau tanggal santri diterima (tanggal masuk pendaftaran di lembaga penagih)
 *   bila ia masuk di tengah bulan; dipotong ke awal tahun ajaran;
 * - tagihan sekali bayar: tanggal acuan FN-2b = tanggal dibuat, dipotong ke rentang tahun ajaran (dan tidak sebelum
 *   tanggal masuk);
 * - tunggakan awal: tanggal tagihan.
 *
 * Sekolah = pendaftaran santri di lembaga lain dalam yayasan (bukan lembaga penagih). Tanggal acuan bisa dihitung
 * ulang dari baris tagihan, sehingga tagihan lama diisi dengan cara yang sama (`finance:record-invoice-scopes`):
 * hasilnya mengikuti riwayat pendaftaran, kelas, dan penempatan asrama yang tercatat.
 */
final class InvoiceScopes
{
    public const SCHOOL = 'SEKOLAH';

    public const DORMITORY = 'ASRAMA';

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly DormitoryResidents $residents,
        private readonly AcademicYears $years,
    ) {}

    /**
     * Rekam lingkup tagihan yang belum direkam (di dalam transaksi pemanggil). Tagihan yang sudah direkam dilewati.
     *
     * @param  list<string>  $invoiceIds
     * @return int jumlah tagihan yang direkam
     */
    public function record(string $tenantId, array $invoiceIds): int
    {
        $invoiceIds = array_values(array_unique(array_filter($invoiceIds, fn (string $id): bool => Str::isUuid($id))));
        $recorded = 0;

        foreach (array_chunk($invoiceIds, 1000) as $chunk) {
            $invoices = array_values(DB::table('fn_invoices')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $chunk)
                ->whereNull('scopes_recorded_at')
                ->get(['id', 'organization_id', 'enrollment_id', 'academic_year_id', 'period', 'is_opening', 'billed_on', 'created_at'])
                ->all());

            $recorded += $this->recordRows($tenantId, $invoices);
        }

        return $recorded;
    }

    /**
     * Rekam lingkup semua tagihan lama yang belum direkam (seluruh yayasan), per kelompok.
     *
     * @param  (callable(int): void)|null  $progress  dipanggil dengan jumlah total yang sudah direkam
     * @return int jumlah tagihan yang direkam
     */
    public function recordPending(int $batch = 1000, ?callable $progress = null): int
    {
        $total = 0;

        while (true) {
            /** @var list<stdClass> $invoices */
            $invoices = DB::table('fn_invoices')
                ->whereNull('scopes_recorded_at')
                ->orderBy('tenant_id')
                ->orderBy('id')
                ->limit(max(1, $batch))
                ->get(['id', 'tenant_id', 'organization_id', 'enrollment_id', 'academic_year_id', 'period', 'is_opening', 'billed_on', 'created_at'])
                ->all();

            if ($invoices === []) {
                return $total;
            }

            $byTenant = [];

            foreach ($invoices as $invoice) {
                $byTenant[(string) $invoice->tenant_id][] = $invoice;
            }

            foreach ($byTenant as $tenantId => $rows) {
                $total += DB::transaction(fn (): int => $this->recordRows((string) $tenantId, $rows));
            }

            if ($progress !== null) {
                $progress($total);
            }
        }
    }

    /**
     * Label lingkup per tagihan untuk tampilan: "MTS-KRW · 8A", "Asrama Putra 3 · Gedung A · Kamar 12".
     *
     * @param  list<string>  $invoiceIds
     * @return array<string, list<array{kind: string, label: string}>> id tagihan → label (sekolah dulu, lalu asrama)
     */
    public function labels(string $tenantId, array $invoiceIds): array
    {
        $invoiceIds = array_values(array_filter($invoiceIds, fn (string $id): bool => Str::isUuid($id)));

        if ($invoiceIds === []) {
            return [];
        }

        $rows = DB::table('fn_invoice_scopes as s')
            ->join('organizations as o', 'o.id', '=', 's.organization_id')
            ->where('s.tenant_id', $tenantId)
            ->whereIn('s.invoice_id', $invoiceIds)
            ->orderBy('s.invoice_id')
            ->orderByRaw("CASE s.kind WHEN 'SEKOLAH' THEN 0 ELSE 1 END")
            ->orderBy('o.code')
            ->orderBy('s.dormitory_name')
            ->get(['s.invoice_id', 's.kind', 'o.code as organization_code', 's.class_name', 's.dormitory_name', 's.building_name', 's.room_name']);

        $labels = [];

        foreach ($rows as $row) {
            $kind = (string) $row->kind;
            $parts = $kind === self::SCHOOL
                ? [(string) $row->organization_code, $row->class_name === null ? 'tanpa kelas' : (string) $row->class_name]
                : [(string) $row->dormitory_name, (string) $row->building_name, 'Kamar '.(string) $row->room_name];

            $labels[(string) $row->invoice_id][] = ['kind' => $kind, 'label' => implode(' · ', $parts)];
        }

        return $labels;
    }

    /**
     * Tanggal acuan lingkup sebuah tagihan (lihat aturan di kepala kelas).
     *
     * @param  array{start_date: string, end_date: string}|null  $year  tahun ajaran tagihan
     */
    public static function referenceDate(stdClass $invoice, ?string $enrolledOn, ?array $year): string
    {
        if ((bool) $invoice->is_opening && $invoice->billed_on !== null) {
            return substr((string) $invoice->billed_on, 0, 10);
        }

        $date = $invoice->period !== null
            ? substr((string) $invoice->period, 0, 10)
            : CarbonImmutable::parse((string) $invoice->created_at, (string) config('app.timezone'))->setTimezone(BusinessClock::timezone())->toDateString();

        if ($year !== null) {
            $date = min(max($date, $year['start_date']), $year['end_date']);
        }

        // Santri yang diterima di tengah bulan: posisinya pada tanggal diterima.
        if ($enrolledOn !== null && $enrolledOn > $date) {
            $date = $enrolledOn;
        }

        return $date;
    }

    /**
     * @param  list<stdClass>  $invoices
     */
    private function recordRows(string $tenantId, array $invoices): int
    {
        if ($invoices === []) {
            return 0;
        }

        $entries = $this->students->enrollmentEntries($tenantId, array_values(array_unique(array_map(fn (stdClass $invoice): string => (string) $invoice->enrollment_id, $invoices))));
        /** @var array<string, array<string, array{start_date: string, end_date: string}>> $years lembaga → tahun ajaran */
        $years = [];
        /** @var array<string, list<array{invoice: stdClass, membership: string}>> $byDate tanggal acuan → tagihan */
        $byDate = [];

        foreach ($invoices as $invoice) {
            $organizationId = (string) $invoice->organization_id;

            if (! isset($years[$organizationId])) {
                $years[$organizationId] = [];

                foreach ($this->years->forOrganization($tenantId, $organizationId) as $year) {
                    $years[$organizationId][$year['id']] = ['start_date' => $year['start_date'], 'end_date' => $year['end_date']];
                }
            }

            $entry = $entries[(string) $invoice->enrollment_id] ?? null;
            $date = self::referenceDate($invoice, $entry['start_date'] ?? null, $years[$organizationId][(string) $invoice->academic_year_id] ?? null);

            $byDate[$date][] = ['invoice' => $invoice, 'membership' => $entry['membership_id'] ?? ''];
        }

        $rows = [];
        $now = now();

        foreach ($byDate as $date => $items) {
            $members = array_values(array_unique(array_filter(array_column($items, 'membership'), fn (string $id): bool => $id !== '')));
            $schools = $this->students->schoolsOn($tenantId, $members, (string) $date);
            $placements = $this->residents->placementsOn($tenantId, $members, (string) $date);

            foreach ($items as $item) {
                $invoice = $item['invoice'];

                foreach ($schools[$item['membership']] ?? [] as $school) {
                    // Lembaga penagih sendiri bukan "sekolah" santri.
                    if ($school['organization_id'] === (string) $invoice->organization_id) {
                        continue;
                    }

                    $rows[] = [
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'invoice_id' => (string) $invoice->id,
                        'kind' => self::SCHOOL,
                        'organization_id' => $school['organization_id'],
                        'class_id' => $school['class_id'],
                        'class_name' => $school['class'] === null ? null : mb_substr($school['class'], 0, 100),
                        'dormitory_id' => null,
                        'dormitory_name' => null,
                        'building_id' => null,
                        'building_name' => null,
                        'room_id' => null,
                        'room_name' => null,
                        'created_at' => $now,
                    ];
                }

                foreach ($placements[$item['membership']] ?? [] as $placement) {
                    $rows[] = [
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenantId,
                        'invoice_id' => (string) $invoice->id,
                        'kind' => self::DORMITORY,
                        'organization_id' => $placement['organization_id'],
                        'class_id' => null,
                        'class_name' => null,
                        'dormitory_id' => $placement['dormitory_id'],
                        'dormitory_name' => mb_substr($placement['dormitory'], 0, 100),
                        'building_id' => $placement['building_id'],
                        'building_name' => mb_substr($placement['building'], 0, 100),
                        'room_id' => $placement['room_id'],
                        'room_name' => mb_substr($placement['room'], 0, 140),
                        'created_at' => $now,
                    ];
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('fn_invoice_scopes')->insert($chunk);
        }

        $ids = array_map(fn (stdClass $invoice): string => (string) $invoice->id, $invoices);

        foreach (array_chunk($ids, 1000) as $chunk) {
            // Kolom ini tidak memengaruhi jurnal, sehingga trigger kunci periode (PB-4) tidak menolaknya.
            DB::table('fn_invoices')->whereIn('id', $chunk)->update(['scopes_recorded_at' => $now]);
        }

        return count($ids);
    }
}
