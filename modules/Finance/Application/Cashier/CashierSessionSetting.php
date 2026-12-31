<?php

namespace Modules\Finance\Application\Cashier;

use Modules\Core\Application\Settings\ScopedSettingResolver;
use Modules\Core\Application\Settings\SettingDefinition;
use Modules\Finance\Application\Authorization\FinanceAccess;

/**
 * Aturan berjenjang `finance.cashier_session_required` (PRD-017 §6): kasir wajib membuka sesi sebelum mencatat transaksi
 * tunai. Bawaan: tidak wajib, supaya cara kerja lama tidak berubah. Diubah pemilik finance.settings.manage.
 */
final class CashierSessionSetting
{
    public const KEY = 'finance.cashier_session_required';

    public function __construct(private readonly ScopedSettingResolver $settings) {}

    public static function definition(): SettingDefinition
    {
        return new SettingDefinition(
            key: self::KEY,
            label: 'Kasir wajib membuka sesi',
            default: false,
            rules: ['required', 'boolean'],
            permission: FinanceAccess::SETTINGS_MANAGE,
        );
    }

    public static function label(mixed $value): string
    {
        return $value === true ? 'Wajib buka sesi' : 'Tidak wajib';
    }

    public function required(string $tenantId, string $organizationId): bool
    {
        return $this->settings->resolve($tenantId, self::KEY, $organizationId)->value === true;
    }
}
