<?php

namespace Modules\Inventory\Application\FundSource;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\FundSource;
use Modules\Inventory\Domain\InventoryException;

/**
 * Sumber dana aset per yayasan (PRD-013 §21.2, OD-IV-74): tambah, ubah, nonaktif/aktif, hapus (hanya yang belum
 * dipakai aset atau penerimaan), isi contoh.
 */
final class ManageFundSources
{
    public const NAME_MAX_LENGTH = 60;

    private const CODE_PATTERN = '/^[A-Z0-9-]{1,20}$/';

    /** @var array<string, string> Isi contoh [ASUMSI §21.2]: kode → nama. */
    private const DEFAULTS = [
        'BOS' => 'BOS',
        'BOSDA' => 'BOSDA',
        'KOMITE' => 'Komite',
        'YAYASAN' => 'Yayasan',
        'HIBAH' => 'Hibah',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return list<array{id: string, code: string, name: string, is_active: bool, used: bool}>
     */
    public function list(string $tenantId): array
    {
        $used = array_flip(array_map('strval', array_merge(
            DB::table('inv_assets')->where('tenant_id', $tenantId)->whereNotNull('fund_source_id')->distinct()->pluck('fund_source_id')->all(),
            DB::table('inv_receipts')->where('tenant_id', $tenantId)->whereNotNull('fund_source_id')->distinct()->pluck('fund_source_id')->all(),
        )));

        return array_values(FundSource::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->orderBy('code')->get()
            ->map(fn (FundSource $source): array => [
                'id' => $source->id,
                'code' => $source->code,
                'name' => $source->name,
                'is_active' => $source->is_active,
                'used' => isset($used[$source->id]),
            ])->all());
    }

    /**
     * Pilihan aktif untuk form, ditambah `$keepId` (sumber dana aset/penerimaan yang sedang diubah walau nonaktif).
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(string $tenantId, ?string $keepId = null): array
    {
        return array_values(FundSource::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where(fn ($query) => $query->where('is_active', true)->when($keepId !== null, fn ($inner) => $inner->orWhere('id', $keepId)))
            ->orderBy('name')
            ->get()
            ->map(fn (FundSource $source): array => ['value' => $source->id, 'label' => $source->name])
            ->all());
    }

    /**
     * Sumber dana aktif milik yayasan ini; null bila kosong. Untuk form penerimaan & Ubah aset.
     *
     * @throws InventoryException
     */
    public function resolve(string $tenantId, mixed $id, string $field = 'fund_source_id', ?string $currentId = null): ?FundSource
    {
        if ($id === null || $id === '') {
            return null;
        }

        $source = is_string($id) ? FundSource::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($id)->first() : null;

        if ($source === null) {
            throw InventoryException::make($field, 'Sumber dana tidak ditemukan.');
        }

        if (! $source->is_active && $source->id !== $currentId) {
            throw InventoryException::make($field, "Sumber dana {$source->name} nonaktif.");
        }

        return $source;
    }

    /**
     * @throws InventoryException
     */
    public function create(string $tenantId, mixed $code, mixed $name): FundSource
    {
        $code = self::cleanCode($code);
        $name = self::cleanName($name);
        $this->assertFree($tenantId, $code, $name, null);

        try {
            return DB::transaction(function () use ($tenantId, $code, $name): FundSource {
                $source = new FundSource;
                $source->fill(['tenant_id' => $tenantId, 'code' => $code, 'name' => $name]);
                $source->save();
                $this->record(InventoryAuditAction::FUND_SOURCE_CREATED, $source, []);

                return $source;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('code', 'Kode atau nama sudah dipakai sumber dana lain.');
        }
    }

    /**
     * @throws InventoryException
     */
    public function update(FundSource $source, mixed $code, mixed $name): FundSource
    {
        $code = self::cleanCode($code);
        $name = self::cleanName($name);
        $this->assertFree($source->tenant_id, $code, $name, $source->id);

        if ($code === $source->code && $name === $source->name) {
            return $source;
        }

        try {
            return DB::transaction(function () use ($source, $code, $name): FundSource {
                $changed = array_values(array_filter([$code !== $source->code ? 'kode' : null, $name !== $source->name ? 'nama' : null]));
                $source->fill(['code' => $code, 'name' => $name]);
                $source->save();
                $this->record(InventoryAuditAction::FUND_SOURCE_UPDATED, $source, ['isian' => $changed]);

                return $source;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('code', 'Kode atau nama sudah dipakai sumber dana lain.');
        }
    }

    public function setActive(FundSource $source, bool $active): FundSource
    {
        if ($source->is_active === $active) {
            return $source;
        }

        return DB::transaction(function () use ($source, $active): FundSource {
            $source->is_active = $active;
            $source->save();
            $this->record($active ? InventoryAuditAction::FUND_SOURCE_REACTIVATED : InventoryAuditAction::FUND_SOURCE_DEACTIVATED, $source, []);

            return $source;
        });
    }

    /**
     * @throws InventoryException sudah dipakai aset atau penerimaan (IV17-7)
     */
    public function delete(FundSource $source): void
    {
        $used = DB::table('inv_assets')->where('fund_source_id', $source->id)->exists()
            || DB::table('inv_receipts')->where('fund_source_id', $source->id)->exists();

        if ($used) {
            throw InventoryException::make('fund_source', "{$source->name} sudah dipakai aset atau penerimaan. Nonaktifkan saja.");
        }

        DB::transaction(function () use ($source): void {
            $this->record(InventoryAuditAction::FUND_SOURCE_DELETED, $source, []);
            $source->delete();
        });
    }

    public function fillDefaults(string $tenantId): int
    {
        return DB::transaction(function () use ($tenantId): int {
            $existing = FundSource::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->get(['code', 'name']);
            $codes = array_flip(array_map('mb_strtoupper', $existing->pluck('code')->all()));
            $names = array_flip(array_map('mb_strtolower', $existing->pluck('name')->all()));
            $added = 0;

            foreach (self::DEFAULTS as $code => $name) {
                if (isset($codes[$code]) || isset($names[mb_strtolower($name)])) {
                    continue;
                }

                $source = new FundSource;
                $source->fill(['tenant_id' => $tenantId, 'code' => $code, 'name' => $name]);
                $source->save();
                $this->record(InventoryAuditAction::FUND_SOURCE_CREATED, $source, ['contoh' => true]);
                $added++;
            }

            return $added;
        });
    }

    /**
     * @throws InventoryException
     */
    public static function cleanCode(mixed $value): string
    {
        $code = is_string($value) ? (string) preg_replace('/\s+/u', '-', mb_strtoupper(trim($value))) : '';

        if ($code === '') {
            throw InventoryException::make('code', 'Kode wajib diisi.');
        }

        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw InventoryException::make('code', 'Kode 1–20 huruf, angka, atau "-" (mis. BOS).');
        }

        return $code;
    }

    /**
     * @throws InventoryException
     */
    public static function cleanName(mixed $value): string
    {
        $name = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        if ($name === '') {
            throw InventoryException::make('name', 'Nama wajib diisi.');
        }

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw InventoryException::make('name', 'Nama paling panjang '.self::NAME_MAX_LENGTH.' karakter.');
        }

        return $name;
    }

    /**
     * @throws InventoryException
     */
    private function assertFree(string $tenantId, string $code, string $name, ?string $exceptId): void
    {
        $others = FundSource::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId));

        if ((clone $others)->whereRaw('upper(code) = ?', [$code])->exists()) {
            throw InventoryException::make('code', "Kode {$code} sudah dipakai sumber dana lain.");
        }

        if ((clone $others)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            throw InventoryException::make('name', "Nama {$name} sudah dipakai sumber dana lain.");
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $action, FundSource $source, array $extra): void
    {
        $this->audit->record($action, InventoryAuditAction::SUBJECT_FUND_SOURCE, $source->id, array_merge(['kode' => $source->code], $extra), tenantId: $source->tenant_id);
    }
}
