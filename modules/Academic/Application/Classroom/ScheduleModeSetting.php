<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Validation\Rule;
use Modules\Core\Application\Settings\ScopedSettingResolver;
use Modules\Core\Application\Settings\SettingDefinition;

/**
 * Aturan berjenjang `academic.schedule_mode` (PRD-002 §27.3, OD-AC-41): cara mengisi jadwal di sebuah lembaga.
 * BEBAS (bawaan) = mengetik jam mulai–selesai; SLOT = memilih nomor jam pelajaran dari paket jam lembaga.
 *
 * Mode hanya membedakan cara mengisi. Yang disimpan di jadwal tetap jam mulai–selesai, sehingga pindah mode
 * tidak mengubah jadwal yang sudah ada dan bentrok guru antar-lembaga tetap terdeteksi.
 */
final class ScheduleModeSetting
{
    public const KEY = 'academic.schedule_mode';

    public const FREE = 'BEBAS';

    public const SLOT = 'SLOT';

    public function __construct(
        private readonly ScopedSettingResolver $settings,
    ) {}

    public static function definition(): SettingDefinition
    {
        return new SettingDefinition(
            key: self::KEY,
            label: 'Metode jadwal',
            default: self::FREE,
            rules: ['required', 'string', Rule::in([self::FREE, self::SLOT])],
        );
    }

    /**
     * @return non-empty-array<string, string> nilai => label, bawaan dulu
     */
    public static function modes(): array
    {
        return [self::FREE => 'Jam bebas', self::SLOT => 'Slot jam pelajaran'];
    }

    public function isSlot(string $tenantId, string $organizationId): bool
    {
        return $this->settings->resolve($tenantId, self::KEY, $organizationId)->value === self::SLOT;
    }
}
