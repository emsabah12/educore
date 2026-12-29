<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Partner\Application\Complaint\ComplaintDirectory;
use Modules\Partner\Application\Complaint\ManageComplaints;
use Modules\Partner\Contracts\CurrentPartner;
use Modules\Partner\Domain\Complaint\ComplaintStatus;
use Modules\Partner\Http\Controllers\Concerns\HandlesPartnerActions;

/**
 * Usaha saya → Komplain (PRD-015 §6.3, §8a; MT-3): penanggung jawab mitra membaca komplain yang diteruskan pesantren
 * dan menanggapinya. Yang belum diteruskan, ditolak, atau milik mitra lain → 404 (MT-U12); pegawai → 403.
 */
final class MyComplaintController
{
    use HandlesPartnerActions;

    public function __construct(
        private readonly CurrentPartner $current,
        private readonly ComplaintDirectory $directory,
        private readonly ManageComplaints $complaints,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('partner/my-complaints', [
            'complaints' => $this->directory->forPartner($this->tenantId(), $this->managedPartnerId(), $request->integer('halaman', 1)),
            'responseMax' => ManageComplaints::BODY_MAX,
        ]);
    }

    public function respond(Request $request, string $complaint): RedirectResponse
    {
        $partnerId = $this->managedPartnerId();
        $row = $this->directory->find($this->tenantId(), $complaint);

        if ($row === null || $row->partner_id !== $partnerId || ! in_array($row->status, ComplaintStatus::FOR_PARTNER, true)) {
            abort(404);
        }

        $this->attempt(fn () => $this->complaints->respond($row, $this->text($request, 'response'), $this->actorId()), "respond-{$row->id}");

        return $this->done('Tanggapan dikirim.');
    }

    private function managedPartnerId(): string
    {
        $partner = $this->current->of($this->tenantId(), $this->actorId()) ?? abort(404);
        abort_unless($partner['is_manager'], 403);

        return $partner['id'];
    }
}
