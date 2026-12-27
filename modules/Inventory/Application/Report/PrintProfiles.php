<?php

namespace Modules\Inventory\Application\Report;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Report\PrintProfile;

/**
 * Identitas cetak per lembaga untuk KIR format pemerintah (PRD-013 §21.3, OD-IV-75). Lembaga tanpa pengaturan memakai
 * pengaturan induk terdekat, lalu bawaan (nama yayasan, Data resmi lembaga: provinsi & kab/kota, nama lembaga).
 *
 * @phpstan-type HeaderLine array{label: string, value: string}
 * @phpstan-type Profile array{title: string, header_lines: list<HeaderLine>, location_code: string, city: string, left_title: string, left_name: string, left_number: string, right_title: string, right_name: string, right_number: string, footer_note: string}
 * @phpstan-type Effective array{profile: Profile, source: 'own'|'parent'|'default', source_name: string|null}
 */
final class PrintProfiles
{
    public const MAX_HEADER_LINES = 7;

    private const TEXT_FIELDS = [
        'title' => [100, 'Judul atas'],
        'location_code' => [40, 'No. kode lokasi'],
        'city' => [60, 'Kota tanda tangan'],
        'left_title' => [60, 'Judul penanda tangan kiri'],
        'left_name' => [100, 'Nama penanda tangan kiri'],
        'left_number' => [30, 'NIP/NIY penanda tangan kiri'],
        'right_title' => [60, 'Judul penanda tangan kanan'],
        'right_name' => [100, 'Nama penanda tangan kanan'],
        'right_number' => [30, 'NIP/NIY penanda tangan kanan'],
        'footer_note' => [300, 'Kalimat kaki'],
    ];

    public function __construct(
        private readonly OrganizationTree $tree,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Pengaturan yang tersimpan untuk lembaga ini saja (untuk form), atau null.
     *
     * @return Profile|null
     */
    public function own(string $tenantId, string $organizationId): ?array
    {
        $profile = PrintProfile::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->first();

        return $profile === null ? null : self::toArray($profile);
    }

    /**
     * Pengaturan yang berlaku: milik lembaga ini, induk terdekat, atau bawaan (§21.3). Isian kosong di pengaturan
     * tersimpan diisi bawaan.
     *
     * @return Effective
     */
    public function effective(string $tenantId, string $organizationId): array
    {
        $defaults = $this->defaults($tenantId, $organizationId);
        $ancestors = $this->tree->ancestorIds($tenantId, $organizationId);
        $profiles = PrintProfile::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereIn('organization_id', $ancestors)->get()->keyBy('organization_id');

        foreach ($ancestors as $depth => $ancestorId) {
            $profile = $profiles->get($ancestorId);

            if ($profile instanceof PrintProfile) {
                $own = self::toArray($profile);
                $merged = $defaults;

                foreach ($own as $key => $value) {
                    if ($value !== '' && $value !== []) {
                        $merged[$key] = $value;
                    }
                }

                return [
                    'profile' => $merged,
                    'source' => $depth === 0 ? 'own' : 'parent',
                    'source_name' => $depth === 0 ? null : (string) DB::table('organizations')->where('id', $ancestorId)->value('name'),
                ];
            }
        }

        return ['profile' => $defaults, 'source' => 'default', 'source_name' => null];
    }

    /**
     * @return Profile
     */
    public function defaults(string $tenantId, string $organizationId): array
    {
        $organization = DB::table('organizations')->where('tenant_id', $tenantId)->where('id', $organizationId)->first(['name', 'province', 'regency']);
        $tenantName = (string) DB::table('tenants')->where('id', $tenantId)->value('name');
        $name = (string) ($organization->name ?? '');
        $lines = [];

        if (($organization->province ?? null) !== null && trim((string) $organization->province) !== '') {
            $lines[] = ['label' => 'Provinsi', 'value' => (string) $organization->province];
        }

        if (($organization->regency ?? null) !== null && trim((string) $organization->regency) !== '') {
            $lines[] = ['label' => 'Kab./Kota', 'value' => (string) $organization->regency];
        }

        $lines[] = ['label' => 'Lembaga', 'value' => $name];

        return [
            'title' => mb_strtoupper($tenantName),
            'header_lines' => $lines,
            'location_code' => '',
            'city' => (string) ($organization->regency ?? ''),
            'left_title' => 'Kepala Unit Kerja',
            'left_name' => '',
            'left_number' => '',
            'right_title' => 'Pengurus Barang',
            'right_name' => '',
            'right_number' => '',
            'footer_note' => "Dilarang memindahkan barang dalam ruangan ini tanpa sepengetahuan Pengurus Barang dan Kepala Unit Kerja {$name}.",
        ];
    }

    /**
     * Simpan (buat atau ganti) pengaturan lembaga ini. Isian kosong = pakai induk/bawaan.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InventoryException
     */
    public function save(string $tenantId, string $organizationId, array $data): void
    {
        $values = [];

        foreach (self::TEXT_FIELDS as $field => [$max, $label]) {
            $raw = $data[$field] ?? null;
            $value = is_string($raw) ? trim((string) preg_replace('/[ \t]+/u', ' ', $raw)) : '';

            if (mb_strlen($value) > $max) {
                throw InventoryException::make($field, "{$label} paling panjang {$max} karakter.");
            }

            $values[$field] = $value === '' ? null : $value;
        }

        $lines = [];
        $rawLines = $data['header_lines'] ?? [];

        if (! is_array($rawLines)) {
            $rawLines = [];
        }

        foreach (array_values($rawLines) as $index => $line) {
            $label = is_array($line) && is_string($line['label'] ?? null) ? trim($line['label']) : '';
            $value = is_array($line) && is_string($line['value'] ?? null) ? trim($line['value']) : '';

            if ($label === '' && $value === '') {
                continue;
            }

            if ($label === '' || $value === '') {
                throw InventoryException::make("header_lines.{$index}", 'Label dan isi baris kepala harus diisi berpasangan.');
            }

            if (mb_strlen($label) > 40 || mb_strlen($value) > 100) {
                throw InventoryException::make("header_lines.{$index}", 'Label baris kepala maks. 40 karakter, isinya maks. 100.');
            }

            $lines[] = ['label' => $label, 'value' => $value];
        }

        if (count($lines) > self::MAX_HEADER_LINES) {
            throw InventoryException::make('header_lines', 'Baris kepala paling banyak '.self::MAX_HEADER_LINES.'.');
        }

        DB::transaction(function () use ($tenantId, $organizationId, $values, $lines): void {
            $profile = PrintProfile::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->lockForUpdate()->first()
                ?? new PrintProfile(['tenant_id' => $tenantId, 'organization_id' => $organizationId]);
            $profile->fill($values + ['header_lines' => $lines]);
            $profile->save();

            $this->audit->record(
                InventoryAuditAction::PRINT_PROFILE_SAVED,
                InventoryAuditAction::SUBJECT_PRINT_PROFILE,
                $profile->id,
                ['baris_kepala' => count($lines)],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );
        });
    }

    /**
     * @return Profile
     */
    private static function toArray(PrintProfile $profile): array
    {
        $result = ['header_lines' => $profile->header_lines];

        foreach (array_keys(self::TEXT_FIELDS) as $field) {
            $result[$field] = (string) ($profile->{$field} ?? '');
        }

        /** @var Profile $result */
        return $result;
    }
}
