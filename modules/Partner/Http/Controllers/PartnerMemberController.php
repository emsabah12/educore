<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Authorization\CoreAccess;
use Modules\Core\Application\Identity\IssuedPassword;
use Modules\Partner\Application\Member\ManagePartnerMembers;
use Modules\Partner\Application\Partner\PartnerDirectory;
use Modules\Partner\Domain\Member\MemberRole;
use Modules\Partner\Domain\Member\PartnerMember;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\PartnerException;
use Modules\Partner\Http\Controllers\Concerns\HandlesPartnerActions;

/**
 * Akun mitra dari halaman Mitra (PRD-015 §6.2): hanya Admin Yayasan (core.memberships.manage tingkat Yayasan, OD-21).
 * Akun baru dari sini hanya untuk penanggung jawab; akun pegawai dibuat mitra sendiri (OD-MT-06).
 */
final class PartnerMemberController
{
    use HandlesPartnerActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly PartnerDirectory $directory,
        private readonly ManagePartnerMembers $members,
    ) {}

    public function store(Request $request, string $partner): RedirectResponse
    {
        $target = $this->partner($partner);
        $issued = $this->attempt(fn (): IssuedPassword => $this->members->createAccount(
            $target, MemberRole::Manager, $this->text($request, 'name'), $this->text($request, 'username'), $this->actorId(), false,
        ), 'member-create');

        return $this->withPassword($issued, 'Akun penanggung jawab dibuat.');
    }

    public function link(Request $request, string $partner): RedirectResponse
    {
        $target = $this->partner($partner);
        $this->attempt(fn (): PartnerMember => $this->members->linkExisting(
            $target,
            MemberRole::tryFrom($this->text($request, 'role')) ?? throw PartnerException::make('role', 'Pilih peran.'),
            $this->text($request, 'login'),
            $this->actorId(),
        ), 'member-link');

        return $this->done('Akun ditautkan ke mitra ini.');
    }

    public function end(string $partner, string $member): RedirectResponse
    {
        $target = $this->partner($partner);
        $row = $this->member($target, $member);
        $this->attempt(fn () => $this->members->end($target, $row, $this->actorId()), "member-end-{$row->id}");

        return $this->done('Akses ke mitra ini diakhiri.');
    }

    public function resetPassword(Request $request, string $partner, string $member): RedirectResponse
    {
        $row = $this->member($this->partner($partner), $member);
        $issued = $this->attempt(fn (): IssuedPassword => $this->members->resetPassword($row, false, $this->sessionId($request)), "member-reset-{$row->id}");

        return $this->withPassword($issued, 'Kata sandi diatur ulang. Sesi login lama akun ini diakhiri.');
    }

    private function partner(string $id): Partner
    {
        $this->authorization->inspectTarget(CoreAccess::MEMBERSHIPS_MANAGE, null, null)->authorize();

        return $this->directory->find($this->tenantId(), $id) ?? abort(404);
    }

    private function member(Partner $partner, string $id): PartnerMember
    {
        return (Str::isUuid($id) ? PartnerMember::query()->where('partner_id', $partner->id)->whereKey($id)->first() : null) ?? abort(404);
    }
}
