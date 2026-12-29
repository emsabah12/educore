<?php

namespace Modules\Partner\Application\Member;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Identity\ManageLoginAccount;
use Modules\Core\Application\Membership\MembershipUses;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Partner\Domain\Member\MemberRole;
use Modules\Partner\Domain\Member\PartnerMember;
use Modules\Partner\Domain\Partner\Partner;

/**
 * Bacaan tautan orang ↔ mitra (PRD-015 §6): siapa saja di sebuah mitra, dan mitra milik pengguna yang login.
 *
 * @phpstan-type MemberRow array{id: string, name: string, login: string|null, role: string, role_label: string, start_on: string, end_on: string|null, can_reset: bool}
 */
final class PartnerMembers
{
    /** Kunci peran "mitra" di registri Core MembershipUses. */
    public const USE_KEY = 'partner.member';

    public function __construct(
        private readonly ManageLoginAccount $accounts,
        private readonly MembershipUses $uses,
    ) {}

    /**
     * Tautan aktif milik anggota ini di mitra yang aktif. Ini SATU-SATUNYA sumber hak Usaha saya, dibaca ulang di
     * setiap permintaan: tautan diakhiri atau mitra dinonaktifkan → null (§6.1).
     */
    public function current(string $tenantId, string $membershipId): ?PartnerMember
    {
        return PartnerMember::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('membership_id', $membershipId)
            ->whereNull('end_on')
            ->whereExists(fn ($query) => $query->select(DB::raw(1))->from('pt_partners as p')
                ->whereColumn('p.id', 'pt_partner_members.partner_id')->where('p.is_active', true))
            ->first();
    }

    /**
     * Dari daftar anggota, mana yang tautan mitranya masih berjalan (termasuk bila mitranya sedang nonaktif).
     *
     * @param  list<string>  $membershipIds
     * @return list<string>
     */
    public static function linkedMembershipIds(string $tenantId, array $membershipIds): array
    {
        $ids = [];

        foreach (DB::table('pt_partner_members')->where('tenant_id', $tenantId)->whereIn('membership_id', $membershipIds)->whereNull('end_on')->pluck('membership_id') as $id) {
            $ids[] = (string) $id;
        }

        return $ids;
    }

    /**
     * Orang di mitra ini, yang aktif dulu. $byPartner = dilihat penanggung jawab mitra: hanya pegawainya, dan tombol
     * atur ulang sandi hanya untuk akun yang boleh ia atur.
     *
     * @return list<MemberRow>
     */
    public function rows(Partner $partner, bool $byPartner): array
    {
        $members = PartnerMember::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $partner->tenant_id)
            ->where('partner_id', $partner->id)
            ->when($byPartner, fn ($query) => $query->where('role', MemberRole::Staff->value))
            ->orderByRaw('end_on IS NOT NULL')->orderByDesc('end_on')->orderByRaw("role <> 'PENANGGUNG_JAWAB'")->orderBy('id')
            ->get();

        $memberships = Membership::query()->with('person')
            ->whereKey($members->map(fn (PartnerMember $member): string => $member->membership_id)->all())->get()->keyBy('id');
        $users = User::query()->whereIn('person_id', $memberships->pluck('person_id')->all())->get()->keyBy('person_id');
        $rows = [];

        foreach ($members as $member) {
            $membership = $memberships->get($member->membership_id);

            if (! $membership instanceof Membership) {
                continue;
            }

            $user = $users->get($membership->person_id);
            $rows[] = [
                'id' => $member->id,
                'name' => $membership->person->name,
                'login' => $user instanceof User ? ManageLoginAccount::loginName($user) : null,
                'role' => $member->role->value,
                'role_label' => $member->role->label(),
                'start_on' => $member->start_on->toDateString(),
                'end_on' => $member->end_on?->toDateString(),
                'can_reset' => $user instanceof User
                    && $this->accounts->restriction($user, $partner->tenant_id) === null
                    && $this->mayReset($member, $byPartner),
            ];
        }

        return $rows;
    }

    /**
     * Siapa boleh mengatur ulang sandi (§6.2): Admin Yayasan untuk semua orang yang masih aktif di mitra; penanggung
     * jawab hanya untuk pegawai aktif yang akunnya dibuat mitra ini dan yang tidak punya peran lain di Educore.
     */
    public function mayReset(PartnerMember $member, bool $byPartner): bool
    {
        if (! $member->isActive()) {
            return false;
        }

        return ! $byPartner || (
            $member->role === MemberRole::Staff
            && $member->account_created_by_partner
            && $this->uses->withOtherUses(self::USE_KEY, $member->tenant_id, [$member->membership_id]) === []
        );
    }
}
