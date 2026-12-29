<?php

namespace Modules\Laundry\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\GuardianChildren;
use Modules\Laundry\Application\Complaint\LaundryCustomers;
use Modules\Laundry\Http\Controllers\Concerns\WorksWithLaundry;
use Modules\Partner\Contracts\ComplaintRejected;
use Modules\Partner\Contracts\GuardianComplaints;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Komplain laundry di portal orang tua/wali "Anak saya" (PRD-015 §8a, MT-3). Akses dari tautan orang tua/wali, bukan
 * role: bukan anaknya → 404 (MT-U14). Mitra yang bisa dipilih hanya yang melayani anak itu.
 */
final class ChildComplaintController
{
    use WorksWithLaundry;

    public function __construct(
        private readonly GuardianChildren $children,
        private readonly LaundryCustomers $customers,
        private readonly GuardianComplaints $complaints,
    ) {}

    public function index(string $student, PartnerUnits $partners): Response
    {
        $child = $this->child($student);
        $served = $this->customers->partnersOf($this->tenantId(), $child['membership_id']);
        $names = $partners->names($this->tenantId(), array_column($served, 'partner_id'));

        return Inertia::render('laundry/child-complaints', [
            'student' => ['id' => $child['id'], 'name' => $child['name']],
            'partners' => array_map(fn (array $row): array => ['value' => "{$row['partner_id']}:{$row['organization_id']}", 'label' => $names[$row['partner_id']] ?? ''], $served),
            'complaints' => $this->complaints->of($this->tenantId(), $this->actorId(), PartnerUnits::LAUNDRY, $child['membership_id']),
        ]);
    }

    public function store(Request $request, string $student): RedirectResponse
    {
        $child = $this->child($student);
        $choice = $request->string('partner')->value();
        $target = null;

        foreach ($this->customers->partnersOf($this->tenantId(), $child['membership_id']) as $row) {
            $target = "{$row['partner_id']}:{$row['organization_id']}" === $choice ? $row : $target;
        }

        try {
            if ($target === null) {
                throw new ComplaintRejected('partner', 'Pilih mitra yang melayani anak Anda.');
            }

            $this->complaints->submit($this->tenantId(), $this->actorId(), $target['partner_id'], $target['organization_id'], PartnerUnits::LAUNDRY, $child['membership_id'], $request->string('body')->value());
        } catch (ComplaintRejected $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()])->errorBag('complaint');
        }

        return $this->done('Komplain terkirim ke pesantren.');
    }

    /**
     * @return array{id: string, membership_id: string, name: string}
     */
    private function child(string $student): array
    {
        return $this->children->child($this->tenantId(), $this->actorId(), $student) ?? abort(404);
    }
}
