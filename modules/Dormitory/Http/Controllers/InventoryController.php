<?php

namespace Modules\Dormitory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Dormitory\Application\Inventory\InventoryDirectory;
use Modules\Dormitory\Application\Inventory\InventoryExport;
use Modules\Dormitory\Application\Inventory\ManageInventory;
use Modules\Dormitory\Application\Supervision\SupervisorDirectory;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Inventory\InventoryCondition;
use Modules\Dormitory\Http\Controllers\Concerns\HandlesFacilityActions;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Inventaris aset kamar (PRD-010 DM-12, OD-DA-16 s.d. OD-DA-18).
 *
 * - Tambah/ubah/hapus barang: `dormitory.facilities.manage` di lembaga pemilik asrama.
 * - Lembar cek: itu, atau wali kamar aktif kamar tersebut.
 * - Ringkasan & unduhan: `dormitory.facilities.view`.
 * - Di luar cakupan → 404; terlihat tanpa hak aksi → 403.
 */
final class InventoryController
{
    use HandlesFacilityActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SupervisorDirectory $supervisors,
        private readonly ManageInventory $inventory,
        private readonly InventoryDirectory $directory,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize(DormitoryAccess::FACILITIES_VIEW);

        $nodes = $this->authorization->visibleNodeIds(DormitoryAccess::FACILITIES_VIEW);
        $dormitories = $this->dormitories($nodes);
        $dormitory = in_array($request->query('asrama'), array_column($dormitories, 'value'), true) ? (string) $request->query('asrama') : null;
        $problemsOnly = $request->boolean('bermasalah');

        $unified = $this->unifiedDormitories($nodes);

        return Inertia::render('dormitory/inventory', [
            'dormitories' => $dormitories,
            'dormitory' => $dormitory,
            'problemsOnly' => $problemsOnly,
            // Asrama yang sudah disatukan ke Sarpras (PRD-013 IV-10) tidak ikut ringkasan DM-12; tampil sebagai tautan.
            'rooms' => array_values(array_filter($this->directory->summary($this->tenantId(), $nodes, $dormitory, $problemsOnly), fn (array $row): bool => ! $row['unified'])),
            'unifiedDormitories' => $dormitory === null ? $unified : array_values(array_filter($unified, fn (array $row): bool => $row['value'] === $dormitory)),
        ]);
    }

    public function export(Request $request, InventoryExport $export): BinaryFileResponse
    {
        Gate::authorize(DormitoryAccess::FACILITIES_VIEW);

        $nodes = $this->authorization->visibleNodeIds(DormitoryAccess::FACILITIES_VIEW);
        $dormitory = in_array($request->query('asrama'), array_column($this->dormitories($nodes), 'value'), true) ? (string) $request->query('asrama') : null;
        $path = tempnam(sys_get_temp_dir(), 'educore-inventaris-');

        if ($path === false) {
            abort(500, 'File inventaris tidak bisa dibuat.');
        }

        $export->write($path, $this->directory->exportRows($this->tenantId(), $nodes, $dormitory));

        return response()
            ->download($path, InventoryExport::fileName(BusinessClock::today()), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    public function store(Request $request, string $room): RedirectResponse
    {
        $target = $this->room($room, DormitoryAccess::FACILITIES_MANAGE);
        $this->attempt(fn (): string => $this->inventory->add($target, $request->string('name')->value(), $request->string('code')->value(), $request->string('quantity')->value(), $request->string('note')->value(), $this->actorId()));

        return $this->done('Barang ditambahkan.');
    }

    public function update(Request $request, string $room, string $item): RedirectResponse
    {
        $target = $this->room($room, DormitoryAccess::FACILITIES_MANAGE);
        $counts = [];

        foreach (InventoryCondition::cases() as $condition) {
            $counts[$condition->value] = $request->string($condition->value)->value();
        }

        $this->attempt(fn () => $this->inventory->update($target, $item, $request->string('name')->value(), $request->string('code')->value(), $request->string('note')->value(), $counts, $this->actorId()));

        return $this->done('Barang disimpan.');
    }

    public function remove(Request $request, string $room, string $item): RedirectResponse
    {
        $target = $this->room($room, DormitoryAccess::FACILITIES_MANAGE);
        $this->attempt(fn () => $this->inventory->remove($target, $item, $request->string('reason')->value(), $this->actorId()));

        return $this->done('Barang dihapus dari daftar.');
    }

    /**
     * Lembar cek inventaris kamar (pengurus atau wali kamar).
     */
    public function sheet(string $room): Response|RedirectResponse
    {
        $target = $this->checkableRoom($room);

        if (ManageInventory::unified($target->dormitory_id)) {
            // PRD-013 IV-10: barang kamar ini dikelola di Sarpras.
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Barang kamar asrama ini sudah dikelola di Sarpras.']);

            return redirect("/sarpras/kamar-asrama/{$target->id}");
        }
        $tenantId = $this->tenantId();
        $dormitory = (string) DB::table('dm_dormitories')->where('id', $target->dormitory_id)->value('name');

        return Inertia::render('dormitory/inventory-check', [
            'room' => ['id' => $target->id, 'code' => $target->code, 'dormitory' => $dormitory],
            'items' => $this->directory->items($tenantId, $target->id),
            'lastCheck' => $this->directory->lastCheck($tenantId, $target->id),
            'conditions' => InventoryCondition::options(),
            'noteMax' => ManageInventory::NOTE_MAX,
            'today' => BusinessClock::todayString(),
            'backUrl' => $this->authorization->allows(DormitoryAccess::FACILITIES_VIEW, $target->organization_id)
                ? "/asrama/kamar/{$target->id}?tab=inventaris"
                : '/kamar-saya',
        ]);
    }

    public function check(Request $request, string $room): RedirectResponse
    {
        $target = $this->checkableRoom($room);
        $items = $request->input('items');
        $result = $this->attempt(fn (): array => $this->inventory->check($target, is_array($items) ? $items : [], $request->string('note')->value(), $this->actorId()));

        $message = $result['problem_units'] === 0
            ? "Inventaris {$target->code} dicek: semua barang baik."
            : "Inventaris {$target->code} dicek: {$result['problem_units']} unit rusak/hilang.";

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect($this->authorization->allows(DormitoryAccess::FACILITIES_VIEW, $target->organization_id)
            ? "/asrama/kamar/{$target->id}?tab=inventaris"
            : '/kamar-saya');
    }

    /**
     * @return array{conditions: list<array{value: string, label: string}>, nameMax: int, codeMax: int, noteMax: int, qtyMax: int}
     */
    public static function options(): array
    {
        return [
            'conditions' => InventoryCondition::options(),
            'nameMax' => ManageInventory::NAME_MAX,
            'codeMax' => ManageInventory::CODE_MAX,
            'noteMax' => ManageInventory::NOTE_MAX,
            'qtyMax' => ManageInventory::QTY_MAX,
        ];
    }

    private function room(string $roomId, string $permission): Room
    {
        $room = Str::isUuid($roomId) ? Room::query()->find($roomId) : null;

        if (! $room instanceof Room) {
            abort(404);
        }

        Gate::authorize($permission, $room);

        return $room;
    }

    /**
     * Kamar yang lembar ceknya boleh diisi: pengelola fasilitas, atau wali kamar aktif kamar itu.
     */
    private function checkableRoom(string $roomId): Room
    {
        $room = Str::isUuid($roomId) ? Room::query()->find($roomId) : null;

        if (! $room instanceof Room) {
            abort(404);
        }

        if (in_array($room->id, $this->supervisors->roomIdsOf($this->tenantId(), $this->actorId()), true)) {
            return $room;
        }

        Gate::authorize(DormitoryAccess::FACILITIES_MANAGE, $room);

        return $room;
    }

    /**
     * Asrama dalam cakupan yang inventarisnya sudah disatukan ke Sarpras (PRD-013 IV-10).
     *
     * @param  list<string>  $nodes
     * @return list<array{value: string, label: string}>
     */
    private function unifiedDormitories(array $nodes): array
    {
        $options = [];

        foreach (DB::table('dm_dormitories')->where('tenant_id', $this->tenantId())->whereIn('organization_id', $nodes)->whereNotNull('inventory_unified_at')->orderBy('name')->get(['id', 'name']) as $row) {
            $options[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return $options;
    }

    /**
     * @param  list<string>  $nodes
     * @return list<array{value: string, label: string}>
     */
    private function dormitories(array $nodes): array
    {
        $options = [];

        foreach (DB::table('dm_dormitories')->where('tenant_id', $this->tenantId())->whereIn('organization_id', $nodes)->orderBy('name')->get(['id', 'name']) as $row) {
            $options[] = ['value' => (string) $row->id, 'label' => (string) $row->name];
        }

        return $options;
    }
}
