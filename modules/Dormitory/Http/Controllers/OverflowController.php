<?php

namespace Modules\Dormitory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Application\Overflow\ManageOverflow;
use Modules\Dormitory\Application\Overflow\OverflowDirectory;
use Modules\Dormitory\Application\Placement\ManagePlacements;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Mutation\EmergencyCategory;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\Dormitory\Http\Controllers\Concerns\HandlesFacilityActions;

/**
 * Kelebihan muatan darurat dengan izin khusus (PRD-010 DM-13).
 *
 * - Lihat: `residents.manage`, `residents.view`, atau `overflow.approve` di lembaga pemilik kamar tujuan.
 * - Ajukan & batalkan (pengaju): `residents.manage` di pemilik kamar tujuan (dan pemilik kamar asal untuk Pindah).
 * - Setujui/tolak: `overflow.approve` di pemilik kamar tujuan, bukan pengajunya.
 * - Di luar cakupan → 404; terlihat tanpa hak aksi → 403.
 */
final class OverflowController
{
    use HandlesFacilityActions;

    private const TABS = ['menunggu', 'berjalan', 'riwayat'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly ManageOverflow $overflow,
        private readonly OverflowDirectory $directory,
    ) {}

    public function index(Request $request): Response
    {
        $nodes = $this->viewNodes();

        if ($nodes === []) {
            abort(403);
        }

        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'menunggu';
        $tenantId = $this->tenantId();
        $manageNodes = $this->authorization->visibleNodeIds(DormitoryAccess::RESIDENTS_MANAGE);
        $page = $this->directory->page($tenantId, $nodes, $tab, max(1, $request->integer('halaman', 1)));
        $rows = [];

        foreach ($page['data'] as $row) {
            $rows[] = $row + [
                'can_decide' => $row['state'] === 'MENUNGGU' && $row['requested_by'] !== $this->actorId()
                    && $this->authorization->allows(DormitoryAccess::OVERFLOW_APPROVE, $row['organization_id']),
                'can_cancel' => $row['state'] === 'MENUNGGU' && $row['requested_by'] === $this->actorId(),
            ];
        }

        return Inertia::render('dormitory/overflow', [
            'tab' => $tab,
            'requests' => array_merge($page, ['data' => $rows]),
            'counts' => [
                'menunggu' => $this->directory->pendingCount($tenantId, $nodes),
                'lewat' => $this->directory->overdueCount($tenantId, $nodes),
            ],
            'canRequest' => $manageNodes !== [],
            'rooms' => $manageNodes === [] ? [] : $this->directory->roomOptions($tenantId, $manageNodes),
            'options' => [
                'categories' => EmergencyCategory::options(),
                'maxDays' => ManageOverflow::MAX_DAYS,
                'maxPerRoom' => ManagePlacements::OVERFLOW_MAX,
                'today' => BusinessClock::todayString(),
            ],
        ]);
    }

    public function candidates(Request $request): JsonResponse
    {
        $room = $this->managedRoom((string) $request->query('kamar'));
        $kind = $request->query('jenis') === ManageOverflow::KIND_MOVE ? ManageOverflow::KIND_MOVE : ManageOverflow::KIND_PLACE;

        return response()->json($this->directory->candidates(
            $this->tenantId(),
            $room,
            $kind,
            mb_substr((string) $request->string('q'), 0, 100),
            $this->authorization->visibleNodeIds(DormitoryAccess::RESIDENTS_MANAGE),
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $room = $this->managedRoom($request->string('room_id')->value());
        $kind = $request->string('kind')->value();
        $placementId = $request->string('placement_id')->value();

        if ($kind === ManageOverflow::KIND_MOVE) {
            $from = Str::isUuid($placementId) ? Placement::query()->find($placementId) : null;

            // Pindah juga butuh hak kelola penghuni di pemilik kamar asal.
            if (! $from instanceof Placement || ! $this->authorization->allows(DormitoryAccess::RESIDENTS_MANAGE, $from->organization_id)) {
                throw ValidationException::withMessages(['membership_id' => 'Pilih santri yang akan dipindah dari kamar dalam cakupan Anda.']);
            }
        }

        $this->attempt(fn (): string => $this->overflow->request($room, [
            'kind' => $kind,
            'membership_id' => $request->string('membership_id')->value(),
            'placement_id' => $placementId === '' ? null : $placementId,
            'category' => $request->string('category')->value(),
            'reason' => $request->string('reason')->value(),
            'until' => $request->string('until')->value(),
        ], $this->actorId()));

        return $this->done('Pengajuan kelebihan muatan darurat dikirim ke Kepala Asrama.');
    }

    public function approve(Request $request, string $overflow): RedirectResponse
    {
        $this->decidable($overflow);
        $this->attempt(fn () => $this->overflow->approve($this->tenantId(), $overflow, $request->string('note')->value(), $this->actorId()));

        return $this->done('Disetujui. Santri sudah ditempatkan sebagai kelebihan muatan darurat (tanpa bed/loker).');
    }

    public function reject(Request $request, string $overflow): RedirectResponse
    {
        $this->decidable($overflow);
        $this->attempt(fn () => $this->overflow->reject($this->tenantId(), $overflow, $request->string('note')->value(), $this->actorId()));

        return $this->done('Pengajuan ditolak.');
    }

    public function cancel(string $overflow): RedirectResponse
    {
        $this->visible($overflow);
        $this->attempt(fn () => $this->overflow->cancel($this->tenantId(), $overflow, $this->actorId()));

        return $this->done('Pengajuan dibatalkan.');
    }

    private function decidable(string $overflow): void
    {
        $organizationId = $this->visible($overflow);

        if (! $this->authorization->allows(DormitoryAccess::OVERFLOW_APPROVE, $organizationId)) {
            abort(403);
        }
    }

    /**
     * @return string lembaga pemilik kamar tujuan
     */
    private function visible(string $overflow): string
    {
        $organizationId = Str::isUuid($overflow)
            ? DB::table('dm_overflow_requests')->where('tenant_id', $this->tenantId())->where('id', $overflow)->value('organization_id')
            : null;

        if ($organizationId === null || ! in_array((string) $organizationId, $this->viewNodes(), true)) {
            abort(404);
        }

        return (string) $organizationId;
    }

    private function managedRoom(string $roomId): Room
    {
        $room = Str::isUuid($roomId) ? Room::query()->find($roomId) : null;

        if (! $room instanceof Room) {
            throw ValidationException::withMessages(['room_id' => 'Pilih kamar tujuan.']);
        }

        if (! $this->authorization->allows(DormitoryAccess::RESIDENTS_MANAGE, $room->organization_id)) {
            abort(in_array($room->organization_id, $this->viewNodes(), true) ? 403 : 404);
        }

        return $room;
    }

    /**
     * @return list<string>
     */
    private function viewNodes(): array
    {
        return array_values(array_unique(array_merge(
            $this->authorization->visibleNodeIds(DormitoryAccess::RESIDENTS_MANAGE),
            $this->authorization->visibleNodeIds(DormitoryAccess::RESIDENTS_VIEW),
            $this->authorization->visibleNodeIds(DormitoryAccess::OVERFLOW_APPROVE),
        )));
    }
}
