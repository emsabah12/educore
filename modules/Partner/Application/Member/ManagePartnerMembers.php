<?php

namespace Modules\Partner\Application\Member;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Identity\IssuedPassword;
use Modules\Core\Application\Identity\ManageLoginAccount;
use Modules\Core\Application\Membership\GrantMembership;
use Modules\Core\Domain\Identity\Exceptions\AccountException;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Person;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\MembershipStatus;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Domain\Member\MemberRole;
use Modules\Partner\Domain\Member\PartnerMember;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\PartnerException;

/**
 * Akun & tautan orang di sebuah mitra (PRD-015 §6, MT-1b). Orangnya TIDAK masuk data pegawai/HR dan tidak diberi role
 * atau penugasan. Hak akses diperiksa pemanggil: Admin Yayasan (halaman Mitra) atau penanggung jawab (Usaha saya,
 * mitranya selalu diambil dari akun yang login).
 */
final class ManagePartnerMembers
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly GrantMembership $memberships,
        private readonly ManageLoginAccount $accounts,
        private readonly PartnerMembers $members,
    ) {}

    /**
     * Orang baru + akun login dengan sandi sementara, semuanya dalam satu transaksi.
     *
     * @throws PartnerException
     */
    public function createAccount(Partner $partner, MemberRole $role, string $name, string $username, string $actorId, bool $byPartner): IssuedPassword
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ($name === '' || mb_strlen($name) > 100) {
            throw PartnerException::make('name', 'Nama wajib diisi, paling panjang 100 karakter.');
        }

        try {
            return DB::transaction(function () use ($partner, $role, $name, $username, $actorId, $byPartner): IssuedPassword {
                $partner = $this->lockActive($partner);
                $person = Person::query()->create(['name' => $name]);
                $membership = $this->memberships->handle($person->id, $partner->tenant_id);
                $issued = $this->accounts->provision($partner->tenant_id, $membership->id, $username, null);
                $this->link($partner, $membership->id, $name, $role, $actorId, $byPartner);

                return $issued;
            });
        } catch (AccountException $exception) {
            throw PartnerException::make($exception->field, $exception->getMessage() === AccountException::usernameTaken()->getMessage() && $byPartner
                ? 'Username ini sudah dipakai. Pilih username lain. Bila orangnya memang sudah punya akun Educore, minta Admin Yayasan menautkannya.'
                : $exception->getMessage());
        } catch (UniqueConstraintViolationException) {
            // Dua orang memakai username yang sama bersamaan: indeks unik database menolak salah satunya.
            throw PartnerException::make('username', AccountException::usernameTaken()->getMessage());
        }
    }

    /**
     * Tautkan orang yang SUDAH punya akun di yayasan ini (mis. orang tua santri). Hanya Admin Yayasan (§6.2).
     *
     * @throws PartnerException
     */
    public function linkExisting(Partner $partner, MemberRole $role, string $login, string $actorId): PartnerMember
    {
        $login = Str::lower(trim($login));
        $user = $login === '' ? null : User::query()->where('username', $login)->orWhere('email', $login)->first();
        $membership = $user === null ? null : Membership::query()->with('person')
            ->where('tenant_id', $partner->tenant_id)->where('person_id', $user->person_id)
            ->where('status', MembershipStatus::Active->value)->first();

        if ($membership === null) {
            throw PartnerException::make('login', 'Akun dengan username atau email ini tidak ditemukan di yayasan ini.');
        }

        $current = PartnerMember::query()->withoutGlobalScope('tenant')->where('tenant_id', $partner->tenant_id)
            ->where('membership_id', $membership->id)->whereNull('end_on')->first();

        if ($current !== null) {
            throw self::alreadyLinked();
        }

        try {
            return DB::transaction(fn (): PartnerMember => $this->link($this->lockActive($partner), $membership->id, $membership->person->name, $role, $actorId, false));
        } catch (UniqueConstraintViolationException) {
            throw self::alreadyLinked();
        }
    }

    /**
     * Akhiri tautan: menu Usaha saya hilang di permintaan berikutnya. Akun loginnya tidak diubah (§6.1).
     *
     * @throws PartnerException
     */
    public function end(Partner $partner, PartnerMember $member, string $actorId): void
    {
        DB::transaction(function () use ($partner, $member, $actorId): void {
            $locked = PartnerMember::query()->withoutGlobalScope('tenant')->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw PartnerException::make('form', 'Orang ini sudah tidak aktif di mitra.');
            }

            $locked->end_on = self::today()->max($locked->start_on);
            $locked->ended_by = $actorId;
            $locked->save();

            $this->record(PartnerAuditAction::MEMBER_ENDED, $partner, $this->nameOf($locked), $locked->role);
        });
    }

    /**
     * @throws PartnerException
     */
    public function resetPassword(PartnerMember $member, bool $byPartner, ?string $currentSessionId): IssuedPassword
    {
        if (! $this->members->mayReset($member, $byPartner)) {
            throw PartnerException::make('form', $byPartner
                ? 'Kata sandi akun ini hanya bisa diatur ulang oleh Admin Yayasan.'
                : 'Orang ini sudah tidak aktif di mitra.');
        }

        try {
            return $this->accounts->resetPassword($member->tenant_id, $member->membership_id, $currentSessionId);
        } catch (AccountException $exception) {
            throw PartnerException::make('form', $exception->getMessage());
        }
    }

    /**
     * @throws PartnerException
     */
    private function lockActive(Partner $partner): Partner
    {
        $locked = Partner::query()->withoutGlobalScope('tenant')->whereKey($partner->id)->lockForUpdate()->firstOrFail();

        if (! $locked->is_active) {
            throw PartnerException::make('form', 'Mitra ini nonaktif. Aktifkan kembali dulu.');
        }

        return $locked;
    }

    private function link(Partner $partner, string $membershipId, string $name, MemberRole $role, string $actorId, bool $byPartner): PartnerMember
    {
        $member = new PartnerMember;
        $member->fill([
            'tenant_id' => $partner->tenant_id,
            'partner_id' => $partner->id,
            'membership_id' => $membershipId,
            'role' => $role,
            'account_created_by_partner' => $byPartner,
            'start_on' => self::today(),
            'created_by' => $actorId,
        ]);
        $member->save();
        $this->record(PartnerAuditAction::MEMBER_ADDED, $partner, $name, $role);

        return $member;
    }

    private function record(string $action, Partner $partner, string $name, MemberRole $role): void
    {
        $this->audit->record($action, 'partner', $partner->id, ['mitra' => $partner->name, 'nama' => $name, 'peran' => $role->label()], tenantId: $partner->tenant_id);
    }

    private function nameOf(PartnerMember $member): string
    {
        return Membership::query()->with('person')->findOrFail($member->membership_id)->person->name;
    }

    private static function alreadyLinked(): PartnerException
    {
        return PartnerException::make('login', 'Orang ini masih aktif di sebuah mitra. Akhiri dulu tautannya; satu orang hanya bisa aktif di satu mitra.');
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
    }
}
