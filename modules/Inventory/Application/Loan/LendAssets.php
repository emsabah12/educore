<?php

namespace Modules\Inventory\Application\Loan;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\ActiveStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Contracts\ActiveEmployees;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Loan\BorrowerKind;
use Modules\Inventory\Domain\Loan\Loan;
use Modules\Inventory\Domain\Loan\LoanStatus;

/**
 * Catat peminjaman langsung oleh petugas (PRD-013 §9.2 butir 1–2, IV-5a): barang langsung berstatus Dipinjam.
 * Hak akses (izin kelola di lembaga pemilik) dicek pemanggil.
 *
 * - Peminjam pegawai aktif (penanggung jawab = dirinya) atau siswa/santri berpendaftaran terbuka (penanggung jawab
 *   pegawai aktif, wajib).
 * - Barang: aset Aktif milik lembaga itu, kondisi Baik, belum dipinjam. Per unit jumlahnya 1; kolektif 1 s.d. jumlah
 *   tersedia (OD-IV-25). Baris aset dikunci `FOR UPDATE` (urut id), jadi dua petugas tidak bisa meminjamkan barang
 *   yang sama bersamaan; semua barang tersimpan atau tidak sama sekali.
 */
final class LendAssets
{
    public const MAX_ITEMS = 50;

    public const BACKDATE_DAYS = 30;

    public const MAX_DAYS = 90;

    public function __construct(
        private readonly ActiveEmployees $employees,
        private readonly ActiveStudents $students,
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<mixed>  $items  daftar ['asset_id' => uuid, 'quantity' => angka]
     *
     * @throws InventoryException
     */
    public function handle(
        string $tenantId,
        string $organizationId,
        mixed $borrowerKind,
        mixed $borrowerId,
        mixed $responsibleId,
        mixed $purpose,
        mixed $loanedOn,
        mixed $dueOn,
        array $items,
        string $actorId,
    ): Loan {
        $kind = BorrowerKind::tryFrom(is_string($borrowerKind) ? $borrowerKind : '')
            ?? throw InventoryException::make('borrower_kind', 'Pilih jenis peminjam: pegawai atau siswa/santri.');
        $borrower = $this->borrower($tenantId, $kind, $borrowerId);
        $responsible = $kind === BorrowerKind::Employee ? $borrower : $this->responsible($tenantId, $responsibleId);
        $purposeText = self::purpose($purpose);
        $from = self::loanDate($loanedOn);
        $until = self::dueDate($dueOn, $from);
        $wanted = self::items($items);

        return DB::transaction(function () use ($tenantId, $organizationId, $kind, $borrower, $responsible, $purposeText, $from, $until, $wanted, $actorId): Loan {
            $ids = array_keys($wanted);
            sort($ids);
            /** @var array<string, Asset> $assets */
            $assets = Asset::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id')->all();

            $lines = [];

            foreach ($wanted as $assetId => [$index, $quantity]) {
                $asset = $this->assertLendable($assets[$assetId] ?? null, $organizationId, $index);
                $lines[] = [$asset, $this->quantity($asset, $quantity, $index)];
            }

            $loan = Loan::query()->create([
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'borrower_id' => $borrower,
                'borrower_kind' => $kind,
                'responsible_id' => $responsible,
                'purpose' => $purposeText,
                'loaned_on' => $from,
                'due_on' => $until,
                'status' => LoanStatus::OnLoan,
                'created_by' => $actorId,
            ]);
            $borrowerName = (string) DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')->where('m.id', $borrower)->value('p.name');

            foreach ($lines as [$asset, $quantity]) {
                DB::table('inv_loan_items')->insert(['id' => (string) Str::uuid7(), 'loan_id' => $loan->id, 'asset_id' => $asset->id, 'quantity' => $quantity]);

                if ($asset->tracking === AssetTracking::Unit) {
                    $asset->status = AssetStatus::Loaned;
                } else {
                    $asset->qty_loaned += $quantity;
                }

                $asset->save();
                $this->history->record($tenantId, $asset->id, AssetEventType::Loaned, $from, [
                    'peminjam' => $borrowerName,
                    'jumlah' => $quantity,
                    'batas_kembali' => $until->toDateString(),
                    'peminjaman' => $loan->id,
                ], $actorId);
            }

            $this->audit->record(InventoryAuditAction::LOAN_CREATED, InventoryAuditAction::SUBJECT_LOAN, $loan->id, [
                'barang' => count($lines),
                'jumlah' => array_sum(array_column($lines, 1)),
            ], organizationId: $organizationId, tenantId: $tenantId);

            return $loan;
        });
    }

    /**
     * @throws InventoryException
     */
    private function borrower(string $tenantId, BorrowerKind $kind, mixed $id): string
    {
        $value = is_string($id) && Str::isUuid($id) ? $id : null;

        if ($kind === BorrowerKind::Employee) {
            if ($value === null || $this->employees->activeMembershipIds($tenantId, [$value]) === []) {
                throw InventoryException::make('borrower_id', 'Pilih peminjam: pegawai aktif.');
            }

            return $value;
        }

        $organizations = array_values(array_map('strval', DB::table('organizations')->where('tenant_id', $tenantId)->pluck('id')->all()));

        if ($value === null || $this->students->withOpenEnrollment($tenantId, [$value], $organizations) === []) {
            throw InventoryException::make('borrower_id', 'Pilih peminjam: siswa/santri yang masih aktif.');
        }

        return $value;
    }

    /**
     * @throws InventoryException
     */
    private function responsible(string $tenantId, mixed $id): string
    {
        if (! is_string($id) || ! Str::isUuid($id) || $this->employees->activeMembershipIds($tenantId, [$id]) === []) {
            throw InventoryException::make('responsible_id', 'Peminjam siswa/santri wajib punya pegawai penanggung jawab.');
        }

        return $id;
    }

    /**
     * @throws InventoryException
     */
    private function assertLendable(?Asset $asset, string $organizationId, int $index): Asset
    {
        $field = "items.{$index}.asset_id";

        if ($asset === null || $asset->organization_id !== $organizationId) {
            throw InventoryException::make($field, 'Barang tidak ditemukan di lembaga ini.');
        }

        if ($asset->status === AssetStatus::Loaned) {
            throw InventoryException::make($field, "{$asset->code} sedang dipinjam.");
        }

        if ($asset->status !== AssetStatus::Active) {
            throw InventoryException::make($field, "{$asset->code} tidak aktif ({$asset->status->label()}).");
        }

        if ($asset->availableToLend() < 1) {
            throw InventoryException::make($field, $asset->tracking === AssetTracking::Unit
                ? "{$asset->code} tidak dalam kondisi Baik; hanya barang Baik yang bisa dipinjam."
                : "{$asset->code} tidak punya jumlah Baik yang tersedia.");
        }

        return $asset;
    }

    /**
     * @throws InventoryException
     */
    private function quantity(Asset $asset, ?int $quantity, int $index): int
    {
        if ($asset->tracking === AssetTracking::Unit) {
            return 1;
        }

        $available = $asset->availableToLend();

        if ($quantity === null || $quantity < 1) {
            throw InventoryException::make("items.{$index}.quantity", "Isi jumlah {$asset->code} yang dipinjam (bilangan bulat ≥ 1).");
        }

        if ($quantity > $available) {
            throw InventoryException::make("items.{$index}.quantity", "{$asset->code} hanya tersedia {$available} buah dalam kondisi Baik.");
        }

        return $quantity;
    }

    /**
     * @param  array<mixed>  $items
     * @return array<string, array{0: int, 1: int|null}> asset_id → [indeks baris, jumlah]
     *
     * @throws InventoryException
     */
    private static function items(array $items): array
    {
        $rows = array_values($items);

        if ($rows === []) {
            throw InventoryException::make('items', 'Pilih minimal satu barang.');
        }

        if (count($rows) > self::MAX_ITEMS) {
            throw InventoryException::make('items', 'Paling banyak '.self::MAX_ITEMS.' barang per peminjaman.');
        }

        $result = [];

        foreach ($rows as $index => $row) {
            $assetId = is_array($row) && is_string($row['asset_id'] ?? null) && Str::isUuid($row['asset_id']) ? $row['asset_id'] : null;

            if ($assetId === null) {
                throw InventoryException::make("items.{$index}.asset_id", 'Pilih barang.');
            }

            if (isset($result[$assetId])) {
                throw InventoryException::make("items.{$index}.asset_id", 'Barang yang sama dipilih dua kali.');
            }

            $raw = $row['quantity'] ?? null;
            $text = is_int($raw) ? (string) $raw : (is_string($raw) ? trim($raw) : '');
            $result[$assetId] = [$index, preg_match('/^\d{1,6}$/', $text) === 1 ? (int) $text : null];
        }

        return $result;
    }

    /**
     * @throws InventoryException
     */
    private static function purpose(mixed $value): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', is_string($value) ? $value : ''));

        if (mb_strlen($text) < 5 || mb_strlen($text) > 200) {
            throw InventoryException::make('purpose', 'Tulis untuk kegiatan apa, 5–200 karakter.');
        }

        return $text;
    }

    /**
     * @throws InventoryException
     */
    private static function loanDate(mixed $value): CarbonImmutable
    {
        $date = self::parse($value) ?? throw InventoryException::make('loaned_on', 'Isi tanggal serah yang benar.');
        $today = self::today();

        if ($date->gt($today)) {
            throw InventoryException::make('loaned_on', 'Tanggal serah tidak boleh di masa depan.');
        }

        if ($date->lt($today->subDays(self::BACKDATE_DAYS))) {
            throw InventoryException::make('loaned_on', 'Tanggal serah paling jauh '.self::BACKDATE_DAYS.' hari lalu.');
        }

        return $date;
    }

    /**
     * @throws InventoryException
     */
    private static function dueDate(mixed $value, CarbonImmutable $from): CarbonImmutable
    {
        $date = self::parse($value) ?? throw InventoryException::make('due_on', 'Isi batas kembali yang benar.');

        if ($date->lt($from)) {
            throw InventoryException::make('due_on', 'Batas kembali tidak boleh sebelum tanggal serah.');
        }

        if ($date->gt($from->addDays(self::MAX_DAYS))) {
            throw InventoryException::make('due_on', 'Batas kembali paling lama '.self::MAX_DAYS.' hari sesudah tanggal serah.');
        }

        return $date;
    }

    private static function parse(mixed $value): ?CarbonImmutable
    {
        $text = is_string($value) ? trim($value) : '';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : null;

        return $date instanceof CarbonImmutable && $date->toDateString() === $text ? $date : null;
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
    }
}
