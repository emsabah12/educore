<?php

namespace Modules\Inventory\Application\Writeoff;

use Modules\Core\Application\Settings\ScopedSettingResolver;
use Modules\Core\Application\Settings\SettingDefinition;
use Modules\Inventory\Application\Authorization\InventoryAccess;

/**
 * Aturan berjenjang `inventory.writeoff_approval_limit` (PRD-013 §11.2 butir 7, OD-IV-14): total nilai perolehan
 * pengajuan penghapusan DI ATAS batas lembaga → perlu persetujuan kedua tingkat Yayasan. Bawaan Rp5.000.000; 0 = tanpa
 * batas. Diatur di Pengaturan → Sarpras (IV-7b).
 */
final class WriteoffApprovalLimitSetting
{
    public const KEY = 'inventory.writeoff_approval_limit';

    public const DEFAULT = 5_000_000;

    public const MAX = 1_000_000_000_000;

    public function __construct(
        private readonly ScopedSettingResolver $settings,
    ) {}

    public static function definition(): SettingDefinition
    {
        return new SettingDefinition(
            key: self::KEY,
            label: 'Batas persetujuan penghapusan aset',
            default: self::DEFAULT,
            rules: ['required', 'integer', 'between:0,'.self::MAX],
            permission: InventoryAccess::CATEGORIES_MANAGE,
        );
    }

    public static function normalize(mixed $value): int
    {
        return is_int($value) && $value >= 0 && $value <= self::MAX ? $value : self::DEFAULT;
    }

    public static function label(int $limit): string
    {
        return $limit === 0 ? 'Tanpa batas (cukup pimpinan lembaga)' : 'Di atas Rp'.number_format($limit, 0, ',', '.').' perlu persetujuan Yayasan';
    }

    public function for(string $tenantId, string $organizationId): int
    {
        return self::normalize($this->settings->resolve($tenantId, self::KEY, $organizationId)->value);
    }
}
