<?php

namespace Modules\Academic\Application\Calendar;

use Illuminate\Auth\Access\AuthorizationException;
use Modules\Core\Application\Settings\ScopedSettingResolver;
use Modules\Core\Application\Settings\SetScopedSetting;
use Modules\Core\Application\Settings\SettingPrecedence;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Settings\Exceptions\SettingException;
use Modules\Core\Domain\Settings\ScopedSetting;

/**
 * Bagian "pilih satu mode per jenjang/lembaga" di halaman Pengaturan akademik: Mode presensi (PRD-002 §17
 * AC-4c) dan Metode jadwal (§27.3 AC-14a). Berisi aturan tersimpan, mode yang berlaku di tiap lembaga aktif,
 * dan penyimpanannya. Hanya Admin Yayasan (dicek pemanggil); hak akses, kunci dari atas, dan audit nilai lama
 * & baru tetap lewat Core.
 *
 * @phpstan-type ModeRule array{id: string, target: string, mode: string, enforced: bool}
 * @phpstan-type ModeUsage array{id: string, name: string, mode: string, source: string}
 */
final class ModeOverview
{
    public function __construct(
        private readonly ScopedSettingResolver $settings,
        private readonly SetScopedSetting $setScopedSetting,
    ) {}

    /**
     * @param  non-empty-array<string, string>  $modes  nilai => label; yang pertama adalah bawaan
     * @return array{rules: list<ModeRule>, usage: list<ModeUsage>, modes: list<array{value: string, label: string}>}
     */
    public function build(string $tenantId, string $key, array $modes): array
    {
        return [
            'rules' => $this->rules($tenantId, $key, $modes),
            'usage' => $this->usage($tenantId, $key, $modes),
            'modes' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($modes), array_values($modes)),
        ];
    }

    /**
     * Target: jenjang terisi & lembaga kosong → semua lembaga berjenjang itu; lembaga terisi → lembaga/unit itu.
     *
     * @throws AuthorizationException
     * @throws SettingException
     */
    public function assign(string $key, ?string $organizationId, ?Jenjang $jenjang, string $mode, bool $enforced): ScopedSetting
    {
        return $this->setScopedSetting->handle($key, $organizationId, $jenjang, $mode, $enforced);
    }

    /**
     * @param  non-empty-array<string, string>  $modes
     * @return list<ModeRule>
     */
    private function rules(string $tenantId, string $key, array $modes): array
    {
        $settings = ScopedSetting::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('key', $key)
            ->get();

        if ($settings->isEmpty()) {
            return [];
        }

        $nodeNames = [];

        foreach (Organization::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereIn('id', $settings->pluck('organization_id')->filter())->get() as $node) {
            $nodeNames[$node->id] = $node->name;
        }

        $rows = [];

        foreach ($settings as $setting) {
            $node = $setting->organization_id === null ? null : ($nodeNames[$setting->organization_id] ?? 'Lembaga tidak dikenal');
            $jenjang = $setting->jenjang?->label();

            if ($node === null) {
                $target = $jenjang === null ? 'Seluruh yayasan' : "Semua {$jenjang}";
            } else {
                $target = $jenjang === null ? $node : "{$jenjang} di {$node}";
            }

            $rows[] = [
                'id' => $setting->id,
                'target' => $target,
                'mode' => self::label($modes, $setting->value),
                'enforced' => $setting->is_enforced,
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp($a['target'], $b['target']));

        return $rows;
    }

    /**
     * @param  non-empty-array<string, string>  $modes
     * @return list<ModeUsage>
     */
    private function usage(string $tenantId, string $key, array $modes): array
    {
        $lembaga = Organization::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get();

        $rows = [];

        foreach ($lembaga as $organization) {
            $resolved = $this->settings->resolve($tenantId, $key, $organization->id);

            $source = match ($resolved->source) {
                SettingPrecedence::SOURCE_ENFORCED => 'Dikunci',
                SettingPrecedence::SOURCE_NEAREST => 'Diatur',
                default => 'Bawaan',
            };

            $rows[] = [
                'id' => $organization->id,
                'name' => $organization->name,
                'mode' => self::label($modes, $resolved->value),
                'source' => $source,
            ];
        }

        return $rows;
    }

    /**
     * Nilai yang tidak dikenal dibaca sebagai bawaan.
     *
     * @param  non-empty-array<string, string>  $modes
     */
    private static function label(array $modes, mixed $value): string
    {
        return is_string($value) && isset($modes[$value]) ? $modes[$value] : $modes[array_key_first($modes)];
    }
}
