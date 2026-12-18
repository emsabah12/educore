<?php

namespace Modules\Finance\Application\Import\Mutation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;

/**
 * Pemetaan impor mutasi (PRD-003 §22.2, FN-8b): kunci dari file mutasi → pendaftaran siswa, supaya impor berikutnya
 * langsung cocok. Jenis kunci: nama pengirim & nomor VA (Bank BJB), nama santri & nomor rekening (Sitrendi).
 *
 * @phpstan-type AliasRow array{id: string, source: string, key_type: string, key_label: string, key_value: string, enrollment_id: string, student: string, class: string|null, created_at: string}
 */
final class PaymentSourceAliases
{
    public const SENDER = 'PENGIRIM_BJB';

    public const VIRTUAL_ACCOUNT = 'VA_BJB';

    public const STUDENT_NAME = 'NAMA_SITRENDI';

    public const ACCOUNT = 'REKENING_SITRENDI';

    public const LABELS = [
        self::SENDER => 'Nama pengirim (BJB)',
        self::VIRTUAL_ACCOUNT => 'Nomor VA (BJB)',
        self::STUDENT_NAME => 'Nama santri (Sitrendi)',
        self::ACCOUNT => 'Nomor rekening (Sitrendi)',
    ];

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Kunci pemetaan yang bisa diambil dari satu baris, urut prioritas (nomor lebih pasti daripada nama).
     *
     * @return array<string, string> jenis kunci → nilai
     */
    public static function keysOf(string $source, MutationRow $row): array
    {
        // BJB: "NO REK" / "PAY VA" di contoh mutasi adalah rekening tujuan lembaga yang dipakai banyak pengirim, bukan
        // VA per santri (OD-FN-12: belum ada) — jadi belum dipakai sebagai kunci. Jenis VA_BJB disiapkan untuk nanti.
        $keys = $source === MutationFile::SOURCE_BJB
            ? [self::SENDER => $row->payer]
            : [self::ACCOUNT => $row->account, self::STUDENT_NAME => $row->studentName];

        return array_filter($keys, fn (?string $value): bool => $value !== null && $value !== '');
    }

    /**
     * Pemetaan yang cocok untuk kunci-kunci ini.
     *
     * @param  list<string>  $values
     * @return array<string, array{enrollment_id: string, organization_id: string}> "JENIS|nilai" → pendaftaran
     */
    public function find(string $tenantId, string $source, array $values): array
    {
        if ($values === []) {
            return [];
        }

        $found = [];

        foreach (array_chunk(array_values(array_unique($values)), 500) as $chunk) {
            foreach (DB::table('fn_payment_source_aliases')
                ->where('tenant_id', $tenantId)
                ->where('source', $source)
                ->whereIn('key_value', $chunk)
                ->get(['key_type', 'key_value', 'enrollment_id', 'organization_id']) as $alias) {
                $found[$alias->key_type.'|'.$alias->key_value] = ['enrollment_id' => (string) $alias->enrollment_id, 'organization_id' => (string) $alias->organization_id];
            }
        }

        return $found;
    }

    /**
     * Simpan (atau ganti) pemetaan. Dipanggil di dalam transaksi impor.
     *
     * @param  list<array{key_type: string, key_value: string, enrollment_id: string}>  $aliases
     */
    public function remember(string $tenantId, string $organizationId, string $source, array $aliases, ?string $membershipId): void
    {
        if ($aliases === []) {
            return;
        }

        $now = now();

        foreach ($aliases as $alias) {
            DB::table('fn_payment_source_aliases')->upsert([[
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'enrollment_id' => $alias['enrollment_id'],
                'source' => $source,
                'key_type' => $alias['key_type'],
                'key_value' => mb_substr($alias['key_value'], 0, 150),
                'created_by_membership_id' => $membershipId,
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['tenant_id', 'source', 'key_type', 'key_value'], ['organization_id', 'enrollment_id', 'created_by_membership_id', 'updated_at']);
        }

        // Tanpa nilai kunci (nama orang) di audit.
        $this->audit->record(
            FinanceAuditAction::PAYMENT_ALIASES_SAVED,
            FinanceAuditAction::SUBJECT_PAYMENT_ALIAS,
            null,
            ['sumber' => $source, 'jumlah' => count($aliases), 'jenis' => array_values(array_unique(array_column($aliases, 'key_type')))],
            organizationId: $organizationId,
            tenantId: $tenantId,
        );
    }

    /**
     * Pemetaan milik lembaga ini (untuk ditampilkan & dihapus).
     *
     * @return list<AliasRow>
     */
    public function forOrganization(string $tenantId, string $organizationId): array
    {
        $rows = DB::table('fn_payment_source_aliases')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->orderBy('source')
            ->orderBy('key_type')
            ->orderBy('key_value')
            ->limit(1000)
            ->get(['id', 'source', 'key_type', 'key_value', 'enrollment_id', 'created_at']);

        $students = $this->students->describe($tenantId, array_values(array_unique(array_map('strval', $rows->pluck('enrollment_id')->all()))));
        $result = [];

        foreach ($rows as $row) {
            $student = $students[(string) $row->enrollment_id] ?? null;
            $result[] = [
                'id' => (string) $row->id,
                'source' => (string) $row->source,
                'key_type' => (string) $row->key_type,
                'key_label' => self::LABELS[(string) $row->key_type] ?? (string) $row->key_type,
                'key_value' => (string) $row->key_value,
                'enrollment_id' => (string) $row->enrollment_id,
                'student' => $student['name'] ?? '(siswa tidak ditemukan)',
                'class' => $student['class'] ?? null,
                'created_at' => CarbonImmutable::parse((string) $row->created_at, 'UTC')->toIso8601String(),
            ];
        }

        return $result;
    }

    /**
     * @throws FinanceException
     */
    public function remove(string $tenantId, string $organizationId, string $aliasId): void
    {
        $alias = Str::isUuid($aliasId)
            ? DB::table('fn_payment_source_aliases')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->where('id', $aliasId)->first(['id', 'source', 'key_type'])
            : null;

        if ($alias === null) {
            throw FinanceException::make('alias', 'Pemetaan tidak ditemukan di lembaga ini.');
        }

        DB::table('fn_payment_source_aliases')->where('id', $alias->id)->delete();

        $this->audit->record(
            FinanceAuditAction::PAYMENT_ALIAS_REMOVED,
            FinanceAuditAction::SUBJECT_PAYMENT_ALIAS,
            (string) $alias->id,
            ['sumber' => (string) $alias->source, 'jenis' => (string) $alias->key_type],
            organizationId: $organizationId,
            tenantId: $tenantId,
        );
    }
}
