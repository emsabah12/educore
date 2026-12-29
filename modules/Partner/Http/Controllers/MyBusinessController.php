<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Identity\IssuedPassword;
use Modules\Partner\Application\Member\ManagePartnerMembers;
use Modules\Partner\Application\Member\PartnerMembers;
use Modules\Partner\Application\Partner\PartnerDirectory;
use Modules\Partner\Domain\Member\MemberRole;
use Modules\Partner\Domain\Member\PartnerMember;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Http\Controllers\Concerns\HandlesPartnerActions;

/**
 * Usaha saya (PRD-015 §6): halaman mitra & pegawainya. Hak datang dari tautan mitra aktif, bukan role.
 *
 * Isolasi: mitranya SELALU diambil dari akun yang login. Tidak ada id mitra di alamat atau isian, jadi tidak ada yang
 * bisa diganti-ganti untuk membuka mitra lain. Bukan orang mitra → 404; pegawai yang mencoba aksi penanggung jawab → 403.
 */
final class MyBusinessController
{
    use HandlesPartnerActions;

    public function __construct(
        private readonly PartnerMembers $directory,
        private readonly ManagePartnerMembers $members,
    ) {}

    public function show(PartnerDirectory $partners): Response
    {
        $member = $this->current();
        $partner = $this->partnerOf($member);
        $isManager = $member->role === MemberRole::Manager;

        return Inertia::render('partner/my-business', [
            // Bukan `name`: kunci itu dipakai props bersama untuk nama aplikasi.
            'businessName' => $partner->name,
            'roleLabel' => $member->role->label(),
            // Data usaha & daftar pegawai hanya dikirim ke penanggung jawab (§6.3).
            'business' => $isManager ? [
                'contact_name' => $partner->contact_name,
                'phone' => $partner->phone,
                'bank_name' => $partner->bank_name,
                'account_number' => $partner->maskedAccountNumber(),
                'account_holder' => $partner->account_holder,
                'units' => $partners->allUnitsOf($partner),
            ] : null,
            'employees' => $isManager ? $this->directory->rows($partner, true) : [],
        ]);
    }

    public function storeEmployee(Request $request): RedirectResponse
    {
        $partner = $this->managedPartner();
        $issued = $this->attempt(fn (): IssuedPassword => $this->members->createAccount(
            $partner, MemberRole::Staff, $this->text($request, 'name'), $this->text($request, 'username'), $this->actorId(), true,
        ), 'member-create');

        return $this->withPassword($issued, 'Akun pegawai dibuat.');
    }

    public function endEmployee(string $member): RedirectResponse
    {
        $partner = $this->managedPartner();
        $row = $this->employee($partner, $member);
        $this->attempt(fn () => $this->members->end($partner, $row, $this->actorId()), "member-end-{$row->id}");

        return $this->done('Akses pegawai diakhiri.');
    }

    public function resetEmployeePassword(string $member): RedirectResponse
    {
        $row = $this->employee($this->managedPartner(), $member);
        $issued = $this->attempt(fn (): IssuedPassword => $this->members->resetPassword($row, true, null), "member-reset-{$row->id}");

        return $this->withPassword($issued, 'Kata sandi diatur ulang. Sesi login lama pegawai ini diakhiri.');
    }

    private function current(): PartnerMember
    {
        return $this->directory->current($this->tenantId(), $this->actorId()) ?? abort(404);
    }

    private function managedPartner(): Partner
    {
        $member = $this->current();
        abort_unless($member->role === MemberRole::Manager, 403);

        return $this->partnerOf($member);
    }

    private function partnerOf(PartnerMember $member): Partner
    {
        return Partner::query()->findOrFail($member->partner_id);
    }

    /** Pegawai mitra ini saja; pegawai mitra lain atau sesama penanggung jawab → 404. */
    private function employee(Partner $partner, string $id): PartnerMember
    {
        return (Str::isUuid($id) ? PartnerMember::query()->where('partner_id', $partner->id)
            ->where('role', MemberRole::Staff->value)->whereKey($id)->first() : null) ?? abort(404);
    }
}
