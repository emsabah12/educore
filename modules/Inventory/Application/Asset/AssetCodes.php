<?php

namespace Modules\Inventory\Application\Asset;

use Illuminate\Support\Facades\DB;

/**
 * Kode barang (PRD-013 OD-IV-05): `{kode lembaga pemilik}-{kode kategori}-{tahun masuk}-{urut ≥ 4 digit}`, unik per
 * yayasan dan tidak pernah dipakai ulang (juga sesudah penerimaan dibatalkan). Nomor urut dipesan atomik lewat
 * `INSERT … ON CONFLICT DO UPDATE … RETURNING`, sehingga dua petugas yang menyimpan bersamaan tidak mendapat nomor
 * yang sama. Dipanggil di dalam transaksi penyimpanan: bila transaksi batal, pesanan nomor ikut batal.
 */
final class AssetCodes
{
    /**
     * Pesan `$count` kode berurutan.
     *
     * @return list<string>
     */
    public function reserve(string $tenantId, string $organizationCode, string $categoryCode, int $year, int $count): array
    {
        $prefix = mb_strtoupper("{$organizationCode}-{$categoryCode}-{$year}");

        /** @var object{last_number: int|string} $row */
        $row = DB::selectOne(
            'INSERT INTO inv_code_counters (tenant_id, prefix, last_number) VALUES (?, ?, ?) '
            .'ON CONFLICT (tenant_id, prefix) DO UPDATE SET last_number = inv_code_counters.last_number + EXCLUDED.last_number '
            .'RETURNING last_number',
            [$tenantId, $prefix, $count],
        );

        $last = (int) $row->last_number;
        $codes = [];

        for ($number = $last - $count + 1; $number <= $last; $number++) {
            $codes[] = $prefix.'-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
        }

        return $codes;
    }
}
