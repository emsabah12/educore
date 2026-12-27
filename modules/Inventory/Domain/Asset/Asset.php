<?php

namespace Modules\Inventory\Domain\Asset;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OwnedByOrganization;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Aset tetap (PRD-013 §6.1): per unit atau kolektif. `organization_id` = lembaga pemilik (hak akses mengikuti kolom
 * ini); `location_id` = ruangan tempat barang berada.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $category_id
 * @property string $location_id
 * @property string|null $receipt_id
 * @property string $code
 * @property string $name
 * @property string|null $brand_model
 * @property string|null $serial_number
 * @property string|null $size IV-17a ukuran
 * @property string|null $material IV-17a bahan
 * @property string|null $fund_source_id IV-17a sumber dana
 * @property string|null $specification
 * @property AssetTracking $tracking
 * @property int $qty_good
 * @property int $qty_minor
 * @property int $qty_major
 * @property int $qty_loaned jumlah kolektif yang sedang dipinjam (IV-5)
 * @property int $qty_repair_good jumlah Baik yang sedang diservis (IV-6b)
 * @property int $qty_repair_minor jumlah Rusak ringan yang sedang diperbaiki (IV-6b)
 * @property int $qty_repair_major jumlah Rusak berat yang sedang diperbaiki (IV-6b)
 * @property int $qty_writeoff_good jumlah Baik yang sedang diajukan dihapus (IV-7a)
 * @property int $qty_writeoff_minor jumlah Rusak ringan yang sedang diajukan dihapus (IV-7a)
 * @property int $qty_writeoff_major jumlah Rusak berat yang sedang diajukan dihapus (IV-7a)
 * @property int $qty_transfer_good jumlah Baik yang sedang diajukan pindah kepemilikan (IV-12a)
 * @property int $qty_transfer_minor jumlah Rusak ringan yang sedang diajukan pindah kepemilikan (IV-12a)
 * @property int $qty_transfer_major jumlah Rusak berat yang sedang diajukan pindah kepemilikan (IV-12a)
 * @property string|null $depreciation_method IV-14 (kosong = ikut kategori)
 * @property int|null $useful_life_months IV-14 (kosong = ikut kategori)
 * @property int|null $residual_value IV-14 nilai residu per satuan (kosong = 0)
 * @property AssetStatus $status
 * @property AcquisitionSource $acquisition_source
 * @property CarbonImmutable $acquired_on
 * @property int|null $unit_value
 * @property string|null $document_number
 * @property string $verify_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Asset extends Model implements OwnedByOrganization
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'inv_assets';

    protected $fillable = [
        'tenant_id', 'organization_id', 'category_id', 'location_id', 'receipt_id', 'code', 'name', 'brand_model',
        'serial_number', 'specification', 'size', 'material', 'fund_source_id', 'tracking', 'qty_good', 'qty_minor', 'qty_major', 'qty_loaned', 'qty_repair_good', 'qty_repair_minor', 'qty_repair_major', 'qty_writeoff_good', 'qty_writeoff_minor', 'qty_writeoff_major', 'qty_transfer_good', 'qty_transfer_minor', 'qty_transfer_major', 'status',
        'acquisition_source', 'acquired_on', 'unit_value', 'document_number',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tracking' => AssetTracking::class,
            'status' => AssetStatus::class,
            'acquisition_source' => AcquisitionSource::class,
            'acquired_on' => 'immutable_date',
            'qty_good' => 'integer',
            'qty_minor' => 'integer',
            'qty_major' => 'integer',
            'qty_loaned' => 'integer',
            'qty_repair_good' => 'integer',
            'qty_repair_minor' => 'integer',
            'qty_repair_major' => 'integer',
            'qty_writeoff_good' => 'integer',
            'qty_writeoff_minor' => 'integer',
            'qty_writeoff_major' => 'integer',
            'qty_transfer_good' => 'integer',
            'qty_transfer_minor' => 'integer',
            'qty_transfer_major' => 'integer',
            'useful_life_months' => 'integer',
            'residual_value' => 'integer',
            'unit_value' => 'integer',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    public function quantity(): int
    {
        return $this->qty_good + $this->qty_minor + $this->qty_major;
    }

    /**
     * Sedang dipinjam (seluruhnya untuk per unit, sebagian untuk kolektif)? Barang seperti ini dikunci: tidak bisa
     * dimutasi, dipecah, atau dikoreksi kondisinya (PRD-013 §9.2 butir 6).
     */
    public function isOnLoan(): bool
    {
        return $this->status === AssetStatus::Loaned || $this->qty_loaned > 0;
    }

    /**
     * Sedang dirawat (seluruhnya untuk per unit, sebagian untuk kolektif)? Dikunci seperti barang dipinjam: tidak bisa
     * dimutasi, dipecah, atau dikoreksi kondisinya (PRD-013 §10.2 butir 1).
     */
    public function isInRepair(): bool
    {
        return $this->status === AssetStatus::InRepair || $this->repairQuantity() > 0;
    }

    public function repairQuantity(): int
    {
        return $this->qty_repair_good + $this->qty_repair_minor + $this->qty_repair_major;
    }

    /** Sedang diajukan dihapus (seluruhnya untuk per unit, sebagian untuk kolektif)? Dikunci seperti barang dirawat (§11.2 butir 4). */
    public function isPendingWriteoff(): bool
    {
        return $this->status === AssetStatus::PendingWriteoff || $this->writeoffQuantity() > 0;
    }

    public function writeoffQuantity(): int
    {
        return $this->qty_writeoff_good + $this->qty_writeoff_minor + $this->qty_writeoff_major;
    }

    /** Sedang diajukan pindah kepemilikan (seluruhnya untuk per unit, sebagian untuk kolektif)? (§16.2 butir 2) */
    public function isPendingTransfer(): bool
    {
        return $this->status === AssetStatus::PendingTransfer || $this->transferQuantity() > 0;
    }

    public function transferQuantity(): int
    {
        return $this->qty_transfer_good + $this->qty_transfer_minor + $this->qty_transfer_major;
    }

    /** Dirawat, diajukan dihapus, atau diajukan pindah: tidak bisa dimutasi, dipecah, atau dikoreksi kondisinya. */
    public function isLockedForChange(): bool
    {
        return $this->isInRepair() || $this->isPendingWriteoff() || $this->isPendingTransfer();
    }

    /** Jumlah Baik yang bebas: tidak dipinjam, tidak diservis, tidak diajukan dihapus/pindah (pinjam & lapor kerusakan). */
    public function freeGood(): int
    {
        return $this->qty_good - $this->qty_loaned - $this->qty_repair_good - $this->qty_writeoff_good - $this->qty_transfer_good;
    }

    /** Rusak ringan yang bebas: tidak dirawat & tidak diajukan dihapus/pindah. */
    public function freeMinor(): int
    {
        return $this->qty_minor - $this->qty_repair_minor - $this->qty_writeoff_minor - $this->qty_transfer_minor;
    }

    /** Rusak berat yang bebas: tidak dirawat & tidak diajukan dihapus/pindah. */
    public function freeMajor(): int
    {
        return $this->qty_major - $this->qty_repair_major - $this->qty_writeoff_major - $this->qty_transfer_major;
    }

    /** Jumlah yang bisa dipinjam sekarang: aset Aktif, kondisi Baik, belum dipinjam, tidak diservis (§9.2 butir 1). */
    public function availableToLend(): int
    {
        return $this->status === AssetStatus::Active ? $this->freeGood() : 0;
    }

    public function owningTenantId(): string
    {
        return $this->tenant_id;
    }

    public function owningOrganizationId(): string
    {
        return $this->organization_id;
    }
}
