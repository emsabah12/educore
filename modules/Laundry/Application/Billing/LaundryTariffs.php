<?php

namespace Modules\Laundry\Application\Billing;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Finance\Contracts\AudienceFees;
use Modules\Finance\Contracts\FeeAudiences;
use Modules\Finance\Contracts\FeeRejected;
use Modules\Laundry\Application\Audit\LaundryAuditAction;
use Modules\Laundry\Domain\LaundryException;

/**
 * Tarif laundry (PRD-014 §6.1): satu form untuk tarif (disimpan Keuangan) dan fee pesantren (disimpan di sini), dalam
 * satu transaksi. Hak mitra selalu dihitung, tidak pernah diisi. Perubahan hanya berlaku untuk tagihan yang terbit
 * sesudahnya karena tarif & fee disalin ke tagihan.
 *
 * @phpstan-type TariffRow array{year_id: string, year: string, is_current: bool, tariff: int|null, fee: int|null, partner_amount: int|null}
 */
final class LaundryTariffs
{
    /** Nama jenis biaya yang dibuat otomatis di Keuangan; bisa diubah di Pengaturan keuangan. */
    private const TYPE_NAME = 'Laundry';

    public function __construct(
        private readonly AudienceFees $fees,
        private readonly AcademicYears $years,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Tahun ajaran kalender lembaga (terbaru dulu) beserta tarifnya.
     *
     * @return list<TariffRow>
     */
    public function rows(string $tenantId, string $organizationId): array
    {
        $tariffs = $this->fees->tariffs($tenantId, FeeAudiences::LAUNDRY, $organizationId);
        $fees = DB::table('ld_fees')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->pluck('amount', 'academic_year_id');
        $rows = [];

        foreach ($this->years->forOrganization($tenantId, $organizationId) as $year) {
            $tariff = $tariffs[$year['id']] ?? null;
            $fee = $fees->get($year['id']);
            $fee = is_numeric($fee) ? (int) $fee : null;
            $rows[] = [
                'year_id' => $year['id'],
                'year' => $year['name'],
                'is_current' => $year['is_current'],
                'tariff' => $tariff,
                'fee' => $fee,
                'partner_amount' => $tariff === null || $fee === null ? null : $tariff - $fee,
            ];
        }

        return $rows;
    }

    /**
     * @throws LaundryException
     */
    public function set(string $tenantId, string $organizationId, string $yearId, mixed $tariff, mixed $fee, string $actorId): void
    {
        $fee = self::rupiah($fee);

        try {
            DB::transaction(function () use ($tenantId, $organizationId, $yearId, $tariff, $fee, $actorId): void {
                // Memeriksa lembaga & tahun ajaran, dan menahan pembuatan tagihan yang sama sampai fee ikut tersimpan.
                $amount = $this->fees->setTariff($tenantId, FeeAudiences::LAUNDRY, self::TYPE_NAME, $organizationId, $yearId, $tariff, $actorId);

                if ($fee > $amount) {
                    throw LaundryException::make('fee', 'Fee pesantren tidak boleh melebihi tarif.');
                }

                $current = DB::table('ld_fees')->where('organization_id', $organizationId)->where('academic_year_id', $yearId)->lockForUpdate()->first(['id', 'amount']);

                if ($current === null) {
                    DB::table('ld_fees')->insert([
                        'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'organization_id' => $organizationId, 'academic_year_id' => $yearId,
                        'amount' => $fee, 'updated_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    DB::table('ld_fees')->where('id', $current->id)->update(['amount' => $fee, 'updated_by' => $actorId, 'updated_at' => now()]);
                }

                $year = null;

                foreach ($this->years->forOrganization($tenantId, $organizationId) as $candidate) {
                    $year = $candidate['id'] === $yearId ? $candidate['name'] : $year;
                }

                $this->audit->record(
                    LaundryAuditAction::FEE_SET,
                    LaundryAuditAction::SUBJECT_ORGANIZATION,
                    $organizationId,
                    ['tahun_ajaran' => $year, 'tarif' => $amount, 'fee' => [$current === null ? null : (int) $current->amount, $fee]],
                    organizationId: $organizationId,
                    tenantId: $tenantId,
                );
            });
        } catch (FeeRejected $exception) {
            throw LaundryException::make(match ($exception->field) {
                'amount' => 'tariff',
                'academic_year_id' => 'academic_year_id',
                default => 'form',
            }, $exception->getMessage());
        }
    }

    /**
     * Fee boleh Rp 0 (seluruh tarif menjadi hak mitra). Menerima "10.000" atau "Rp 10.000".
     *
     * @throws LaundryException
     */
    private static function rupiah(mixed $value): int
    {
        $text = is_string($value) || is_int($value) ? (string) preg_replace('/^rp\s*/i', '', trim((string) $value)) : '';

        if (preg_match('/^(\d{1,9}|\d{1,3}(\.\d{3}){1,2})$/', $text) !== 1) {
            throw LaundryException::make('fee', 'Fee pesantren wajib diisi dengan angka rupiah, mis. 10.000. Isi 0 bila tidak ada fee.');
        }

        return (int) str_replace('.', '', $text);
    }
}
