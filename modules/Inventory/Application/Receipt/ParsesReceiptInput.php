<?php

namespace Modules\Inventory\Application\Receipt;

use Carbon\CarbonImmutable;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Domain\InventoryException;

/**
 * Pemeriksaan isian dokumen penerimaan yang sama untuk aset tetap (IV-2a, §6.2) dan barang habis pakai (IV-4a,
 * §8.3): lembaga pemilik aktif, tanggal masuk ≤ hari ini & ≤ 1 tahun lalu, teks berbatas, angka bulat.
 */
trait ParsesReceiptInput
{
    /**
     * @throws InventoryException
     */
    private function owner(string $tenantId, ?string $organizationId): Organization
    {
        $owner = $organizationId === null ? null : Organization::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereKey($organizationId)
            ->where('status', OrganizationStatus::Active->value)
            ->first();

        if (! $owner instanceof Organization) {
            throw InventoryException::make('organization_id', 'Pilih lembaga pemilik barang.');
        }

        return $owner;
    }

    /**
     * @throws InventoryException
     */
    private static function date(mixed $value, string $olderHint = 'Barang yang lebih lama dimasukkan lewat impor aset lama.'): CarbonImmutable
    {
        $text = self::text($value);

        if ($text === null) {
            throw InventoryException::make('received_on', 'Isi tanggal masuk.');
        }

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : null;

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $text) {
            throw InventoryException::make('received_on', 'Format tanggal tidak dikenali.');
        }

        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();

        if ($date->gt($today)) {
            throw InventoryException::make('received_on', 'Tanggal masuk tidak boleh di masa depan.');
        }

        if ($date->lt($today->subDays(ReceiveAssets::BACKDATE_DAYS))) {
            throw InventoryException::make('received_on', trim('Tanggal masuk paling jauh 1 tahun lalu. '.$olderHint));
        }

        return $date;
    }

    /**
     * @throws InventoryException
     */
    private static function integer(mixed $value, string $field, string $label): int
    {
        $text = is_int($value) ? (string) $value : str_replace(['.', ' '], '', (string) self::text($value));

        if ($text === '' || preg_match('/^\d{1,13}$/', $text) !== 1) {
            throw InventoryException::make($field, "{$label} harus berupa angka bulat.");
        }

        return (int) $text;
    }

    /**
     * @throws InventoryException
     */
    private static function limited(mixed $value, int $max, string $field, string $label): ?string
    {
        $text = self::text($value);

        if ($text !== null && mb_strlen($text) > $max) {
            throw InventoryException::make($field, "{$label} paling panjang {$max} karakter.");
        }

        return $text;
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = trim((string) preg_replace('/[ \t]+/u', ' ', (string) $value));

        return $text === '' ? null : $text;
    }
}
