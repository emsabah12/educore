<?php

namespace Modules\Partner\Application\Partner;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Application\Settlement\ManageSettlements;
use Modules\Partner\Contracts\PartnerUsages;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\Partner\PartnerUnit;
use Modules\Partner\Domain\PartnerException;

/**
 * Tambah, ubah, nonaktif/aktif mitra dan tempat usahanya (PRD-015 §4–§5). Pemanggil wajib sudah memeriksa
 * `partner.partners.manage` di tingkat Yayasan.
 */
final class ManagePartners
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PartnerUsages $usages,
    ) {}

    /**
     * @throws PartnerException
     */
    public function create(string $tenantId, PartnerInput $input): Partner
    {
        $this->assertNameFree($tenantId, $input->name(), null);

        return $this->guardName(fn (): Partner => DB::transaction(function () use ($tenantId, $input): Partner {
            $partner = new Partner;
            $partner->fill(['tenant_id' => $tenantId] + $input->toArray());
            $partner->save();
            $this->recordPartner(PartnerAuditAction::PARTNER_CREATED, $partner);

            return $partner;
        }));
    }

    /**
     * @throws PartnerException
     */
    public function update(Partner $partner, PartnerInput $input): Partner
    {
        $this->assertNameFree($partner->tenant_id, $input->name(), $partner->id);

        return $this->guardName(fn (): Partner => DB::transaction(function () use ($partner, $input): Partner {
            $partner->fill($input->toArray());
            $changed = array_keys($partner->getDirty());

            if ($changed !== []) {
                $partner->save();
                // Hanya nama isian; nomor rekening & HP tidak boleh masuk audit (§5 butir 2, §9).
                $this->recordPartner(PartnerAuditAction::PARTNER_UPDATED, $partner, ['isian' => PartnerInput::auditNames($changed)]);
            }

            return $partner;
        }));
    }

    /**
     * Dinonaktifkan hanya bila usahanya tidak lagi punya peserta dan settlementnya selesai (PRD-015 §5 butir 1).
     *
     * @throws PartnerException
     */
    public function setActive(Partner $partner, bool $active): Partner
    {
        if ($partner->is_active === $active) {
            return $partner;
        }

        return DB::transaction(function () use ($partner, $active): Partner {
            // Kunci dulu, baru hitung: penambahan peserta yang sedang berjalan ditunggu selesai (PartnerUnits::lockSelectable).
            Partner::query()->withoutGlobalScope('tenant')->whereKey($partner->id)->lockForUpdate()->firstOrFail();

            if (! $active) {
                $this->assertUnused($this->usages->describe($partner->tenant_id, $partner->id));
                $this->assertSettled(ManageSettlements::unfinished($partner->tenant_id, $partner->id));
            }

            $partner->is_active = $active;
            $partner->save();
            $this->recordPartner($active ? PartnerAuditAction::PARTNER_REACTIVATED : PartnerAuditAction::PARTNER_DEACTIVATED, $partner);

            return $partner;
        });
    }

    /**
     * Hanya node LEMBAGA aktif, karena tagihan & kas hanya ada di sana (PRD-003 §12, PRD-004 §3).
     *
     * @throws PartnerException
     */
    public function addUnit(Partner $partner, string $organizationId, BusinessKind $kind): PartnerUnit
    {
        if (! $partner->is_active) {
            throw PartnerException::make('organization_id', 'Mitra ini nonaktif. Aktifkan kembali dulu.');
        }

        $organization = Organization::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $partner->tenant_id)->whereKey($organizationId)->first();

        if ($organization === null || $organization->type !== OrganizationType::Lembaga || ! $organization->isActive()) {
            throw PartnerException::make('organization_id', 'Pilih lembaga yang aktif.');
        }

        $duplicate = PartnerException::make('organization_id', "{$partner->name} sudah punya usaha {$kind->label()} di {$organization->name}.");

        if (PartnerUnit::query()->withoutGlobalScope('tenant')->where('partner_id', $partner->id)
            ->where('organization_id', $organization->id)->where('kind', $kind->value)->exists()) {
            throw $duplicate;
        }

        try {
            return DB::transaction(function () use ($partner, $organization, $kind): PartnerUnit {
                $unit = new PartnerUnit;
                $unit->fill(['tenant_id' => $partner->tenant_id, 'partner_id' => $partner->id, 'organization_id' => $organization->id, 'kind' => $kind]);
                $unit->save();
                $this->recordUnit(PartnerAuditAction::UNIT_ADDED, $partner, $unit);

                return $unit;
            });
        } catch (UniqueConstraintViolationException) {
            throw $duplicate;
        }
    }

    /**
     * @throws PartnerException
     */
    public function setUnitActive(Partner $partner, PartnerUnit $unit, bool $active): PartnerUnit
    {
        if ($unit->is_active === $active) {
            return $unit;
        }

        if ($active && ! $partner->is_active) {
            throw PartnerException::make('form', 'Mitra ini nonaktif. Aktifkan kembali mitranya dulu.');
        }

        return DB::transaction(function () use ($partner, $unit, $active): PartnerUnit {
            PartnerUnit::query()->withoutGlobalScope('tenant')->whereKey($unit->id)->lockForUpdate()->firstOrFail();

            if (! $active) {
                $this->assertUnused($this->usages->describe($unit->tenant_id, $partner->id, $unit->kind->value, $unit->organization_id));
                $this->assertSettled(ManageSettlements::unfinished($unit->tenant_id, $partner->id, $unit->organization_id));
            }

            $unit->is_active = $active;
            $unit->save();
            $this->recordUnit($active ? PartnerAuditAction::UNIT_REACTIVATED : PartnerAuditAction::UNIT_DEACTIVATED, $partner, $unit);

            return $unit;
        });
    }

    /**
     * @throws PartnerException
     */
    private function assertUnused(?string $usage): void
    {
        if ($usage !== null) {
            throw PartnerException::make('form', "Masih ada {$usage}. Pindahkan ke mitra lain atau hentikan dulu.");
        }
    }

    /**
     * @param  list<string>  $numbers
     *
     * @throws PartnerException
     */
    private function assertSettled(array $numbers): void
    {
        if ($numbers !== []) {
            throw PartnerException::make('form', 'Masih ada settlement yang belum selesai: '.implode(', ', $numbers).'. Bayar atau batalkan dulu.');
        }
    }

    private function assertNameFree(string $tenantId, string $name, ?string $exceptId): void
    {
        $taken = Partner::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw self::nameTaken();
        }
    }

    /**
     * Dua petugas menyimpan nama yang sama bersamaan: indeks unik database menolak salah satunya.
     *
     * @param  callable(): Partner  $save
     */
    private function guardName(callable $save): Partner
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw self::nameTaken();
        }
    }

    private static function nameTaken(): PartnerException
    {
        return PartnerException::make('name', 'Nama usaha ini sudah dipakai mitra lain.');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function recordPartner(string $action, Partner $partner, array $changes = []): void
    {
        $this->audit->record($action, 'partner', $partner->id, ['mitra' => $partner->name] + $changes, tenantId: $partner->tenant_id);
    }

    private function recordUnit(string $action, Partner $partner, PartnerUnit $unit): void
    {
        $this->audit->record($action, 'partner', $partner->id, ['mitra' => $partner->name, 'jenis_usaha' => $unit->kind->label()], $unit->organization_id, $partner->tenant_id);
    }
}
