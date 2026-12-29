<?php

namespace Modules\Core\Application\Membership;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Peran seorang anggota yayasan menurut tiap modul (pegawai, siswa, orang tua/wali, mitra), didaftarkan modul saat
 * boot; pola sama dengan DashboardCards. Core menambahkan sendiri "petugas" (punya role atau penugasan).
 *
 * Dipakai sebelum akun seseorang boleh diatur oleh pihak yang bukan Admin Yayasan (operator akademik untuk orang
 * tua, penanggung jawab mitra untuk pegawainya): bila orangnya punya peran LAIN, akunnya hanya boleh diatur Admin
 * Yayasan. Tanpa ini, mis. penanggung jawab mitra bisa mengatur ulang sandi orang yang juga bendahara (PRD-015 §6.2).
 */
final class MembershipUses
{
    /** @var array<string, Closure(string, list<string>): list<string>> */
    private array $resolvers = [];

    /**
     * @param  Closure(string $tenantId, list<string> $membershipIds): list<string>  $resolver  mengembalikan id yang memegang peran ini
     */
    public function register(string $key, Closure $resolver): self
    {
        $this->resolvers[$key] = $resolver;

        return $this;
    }

    /**
     * Anggota yang punya peran selain $exceptKey.
     *
     * @param  list<string>  $membershipIds
     * @return list<string>
     */
    public function withOtherUses(string $exceptKey, string $tenantId, array $membershipIds): array
    {
        if ($membershipIds === []) {
            return [];
        }

        $found = [];

        foreach ($this->resolvers as $key => $resolver) {
            if ($key !== $exceptKey) {
                array_push($found, ...$resolver($tenantId, $membershipIds));
            }
        }

        foreach (['membership_roles', 'organizational_assignments'] as $table) {
            foreach (DB::table($table)->where('tenant_id', $tenantId)->whereIn('membership_id', $membershipIds)->pluck('membership_id') as $id) {
                $found[] = (string) $id;
            }
        }

        return array_values(array_unique($found));
    }
}
