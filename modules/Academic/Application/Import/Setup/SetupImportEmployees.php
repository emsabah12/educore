<?php

namespace Modules\Academic\Application\Import\Setup;

use Modules\HR\Contracts\ActiveEmployees;

/**
 * Mencocokkan isian pegawai di file impor (wali kelas, pengampu) dengan pegawai aktif lembaga: nomor induk
 * pegawai (tepat, huruf besar/kecil diabaikan) atau nama (tepat, huruf besar/kecil & spasi ganda diabaikan).
 */
final class SetupImportEmployees
{
    public function __construct(
        private readonly ActiveEmployees $employees,
    ) {}

    /**
     * @return array{id: string, name: string}|string pegawai, atau pesan kesalahan
     */
    public function resolve(SetupImportContext $context, string $text): array|string
    {
        /** @var list<array{id: string, name: string, number: string|null}> $list */
        $list = $context->cache['employees'] ??= $this->employees->lookupInOrganization($context->tenantId, $context->organization->id);
        $wanted = self::normalize($text);

        foreach ($list as $employee) {
            if ($employee['number'] !== null && mb_strtoupper($employee['number']) === mb_strtoupper(trim($text))) {
                return ['id' => $employee['id'], 'name' => $employee['name']];
            }
        }

        $matches = array_values(array_filter($list, fn (array $employee): bool => self::normalize($employee['name']) === $wanted));

        return match (count($matches)) {
            0 => "Pegawai aktif \"{$text}\" tidak ditemukan di {$context->organization->name}. Isi nomor induk atau nama persis seperti di menu Pegawai.",
            1 => ['id' => $matches[0]['id'], 'name' => $matches[0]['name']],
            default => "Ada lebih dari satu pegawai bernama \"{$text}\". Isi nomor induk pegawainya.",
        };
    }

    /**
     * Daftar rujukan untuk lembar Petunjuk.
     *
     * @return list<list<string>>
     */
    public function reference(SetupImportContext $context): array
    {
        /** @var list<array{id: string, name: string, number: string|null}> $list */
        $list = $context->cache['employees'] ??= $this->employees->lookupInOrganization($context->tenantId, $context->organization->id);

        return array_map(fn (array $employee): array => [$employee['name'], $employee['number'] ?? '-'], $list);
    }

    private static function normalize(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }
}
