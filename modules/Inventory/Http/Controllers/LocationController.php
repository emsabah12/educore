<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Contracts\DormitoryFacilities;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Dormitory\DormitoryLocations;
use Modules\Inventory\Application\Location\LocationDirectory;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomPic;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Halaman Pengaturan → Lokasi & PIC ruangan (PRD-013 §5.2–§5.3). Lihat: `inventory.items.view`; ubah: `inventory.items.manage`
 * di node lembaga pemilik pohon (Gate dengan datanya: di luar cakupan 404, tanpa izin 403). Aturan ada di
 * ManageLocations & ManageRoomPics.
 */
final class LocationController
{
    use HandlesInventoryActions;

    public function __construct(private readonly AuthorizationService $authorization) {}

    public function index(Request $request, LocationDirectory $directory, DormitoryFacilities $facilities, DormitoryLocations $dormitoryLinks): Response
    {
        Gate::authorize(InventoryAccess::VIEW);

        $owners = $directory->ownerOptions($this->tenantId(), $this->authorization->visibleNodeIds(InventoryAccess::VIEW));
        $requested = $request->query('lembaga');
        $values = array_column($owners, 'value');
        // Tanpa pilihan: lembaga pertama yang sudah punya pohon lokasi, supaya halaman tidak dibuka kosong.
        $owner = is_string($requested) && in_array($requested, $values, true) ? $requested : ($directory->firstOwnerWithLocations($this->tenantId(), $values) ?? $values[0] ?? null);
        $includeInactive = $request->query('status') === 'semua';
        $nodes = $owner === null ? [] : $directory->tree($this->tenantId(), $owner, $includeInactive);
        $selected = $request->query('lokasi');
        $selectedId = is_string($selected) && in_array($selected, array_column($nodes, 'id'), true) ? $selected : null;
        $canManage = $owner !== null && $this->authorization->allows(InventoryAccess::MANAGE, $owner);

        return Inertia::render('inventory/locations', [
            'filters' => ['lembaga' => $owner, 'status' => $includeInactive ? 'semua' : 'aktif', 'lokasi' => $selectedId],
            'owners' => $owners,
            'canManage' => $canManage,
            'nodes' => $nodes,
            'moveTargets' => $selectedId === null ? [] : $directory->moveTargets(Location::query()->findOrFail($selectedId)),
            'roomTypes' => RoomType::options(),
            'today' => BusinessClock::todayString(),
            'noteMax' => ManageRoomPics::NOTE_MAX_LENGTH,
            // IV-10 (§14.2): asrama milik lembaga ini & kamar asrama yang bisa ditautkan ke ruangan terpilih.
            'dormitoryCount' => $canManage ? count($facilities->dormitoriesOwnedBy($this->tenantId(), $owner)) : 0,
            'dormitoryRoomOptions' => $canManage && $selectedId !== null ? $dormitoryLinks->linkOptions(Location::query()->findOrFail($selectedId)) : [],
        ]);
    }

    public function store(Request $request, ManageLocations $locations): RedirectResponse
    {
        $request->validateWithBag('location', [
            'organization_id' => ['required', 'uuid'],
            'parent_id' => ['nullable', 'uuid'],
            'level' => ['required', Rule::enum(LocationLevel::class)],
            'code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:'.ManageLocations::NAME_MAX_LENGTH],
            'room_type' => ['nullable', Rule::enum(RoomType::class)],
        ], $this->messages());

        $parentId = self::optional($request->input('parent_id'));

        if ($parentId !== null) {
            Gate::authorize(InventoryAccess::MANAGE, $this->location($parentId));
        } else {
            $organization = Organization::query()->find($request->string('organization_id')->value());

            if (! $organization instanceof Organization) {
                abort(404);
            }

            Gate::authorize(InventoryAccess::MANAGE, $organization);
        }

        $location = $this->attempt(fn (): Location => $locations->create(
            $this->tenantId(),
            $request->string('organization_id')->value(),
            $parentId,
            LocationLevel::from($request->string('level')->value()),
            $request->input('code'),
            $request->input('name'),
            RoomType::tryFrom($request->string('room_type')->value()),
        ), 'location');

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$location->level->label()} {$location->name} ditambahkan."]);

        return redirect()->route('inventory.locations.index', ['lembaga' => $location->organization_id, 'lokasi' => $location->id]);
    }

    public function update(Request $request, string $location, ManageLocations $locations): RedirectResponse
    {
        $target = $this->managed($location);
        $request->validateWithBag('edit', [
            'code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:'.ManageLocations::NAME_MAX_LENGTH],
            'room_type' => ['nullable', Rule::enum(RoomType::class)],
        ], $this->messages());

        $this->attempt(fn (): Location => $locations->update(
            $target,
            $request->input('code'),
            $request->input('name'),
            RoomType::tryFrom($request->string('room_type')->value()),
        ), 'edit');

        return $this->done('Lokasi disimpan.');
    }

    public function move(Request $request, string $location, ManageLocations $locations): RedirectResponse
    {
        $target = $this->managed($location);
        $request->validateWithBag('move', ['parent_id' => ['required', 'uuid']], ['parent_id.required' => 'Pilih tempat tujuan.']);
        Gate::authorize(InventoryAccess::MANAGE, $this->location($request->string('parent_id')->value()));

        $this->attempt(fn (): Location => $locations->move($target, $request->string('parent_id')->value()), 'move');

        return $this->done("{$target->name} dipindahkan.");
    }

    public function deactivate(string $location, ManageLocations $locations): RedirectResponse
    {
        $target = $this->managed($location);
        $this->attempt(fn (): Location => $locations->setActive($target, false), "status-{$target->id}");

        return $this->done("{$target->name} dinonaktifkan.");
    }

    public function activate(string $location, ManageLocations $locations): RedirectResponse
    {
        $target = $this->managed($location);
        $this->attempt(fn (): Location => $locations->setActive($target, true), "status-{$target->id}");

        return $this->done("{$target->name} diaktifkan kembali.");
    }

    public function destroy(string $location, ManageLocations $locations): RedirectResponse
    {
        $target = $this->managed($location);
        $this->attempt(fn () => $locations->delete($target), "delete-{$target->id}");

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$target->name} dihapus."]);

        return redirect()->route('inventory.locations.index', ['lembaga' => $target->organization_id, 'lokasi' => $target->parent_id]);
    }

    /**
     * Calon PIC (pegawai aktif) untuk pop-up Tugaskan PIC (JSON).
     */
    public function candidates(Request $request, string $location, LocationDirectory $directory): JsonResponse
    {
        $this->managed($location);
        $query = mb_substr(trim((string) $request->query('q')), 0, 100);

        return response()->json(['candidates' => $query === '' ? [] : $directory->candidates($this->tenantId(), $query)]);
    }

    public function assignPic(Request $request, string $location, ManageRoomPics $pics): RedirectResponse
    {
        $target = $this->managed($location);
        $request->validateWithBag('pic', [
            'membership_id' => ['required', 'uuid'],
            'date' => ['required', 'string', 'max:10'],
            'note' => ['nullable', 'string', 'max:'.ManageRoomPics::NOTE_MAX_LENGTH],
        ], [
            'membership_id.required' => 'Pilih pegawai dulu.',
            'membership_id.uuid' => 'Pilih pegawai dari hasil pencarian.',
            'date.required' => 'Isi tanggal mulai.',
        ]);

        $this->attempt(fn (): RoomPic => $pics->assign(
            $this->tenantId(),
            $target->id,
            $request->string('membership_id')->value(),
            $request->string('date')->value(),
            self::optional($request->input('note')),
            $this->actorId(),
        ), 'pic');

        return $this->done('PIC ruangan disimpan.');
    }

    public function endPic(Request $request, string $pic, ManageRoomPics $pics): RedirectResponse
    {
        $target = Str::isUuid($pic) ? RoomPic::query()->find($pic) : null;

        if (! $target instanceof RoomPic) {
            abort(404);
        }

        Gate::authorize(InventoryAccess::MANAGE, $target);
        $bag = "end-pic-{$target->id}";
        $request->validateWithBag($bag, ['date' => ['required', 'string', 'max:10']], ['date.required' => 'Isi tanggal selesai.']);

        $this->attempt(fn (): RoomPic => $pics->end($this->tenantId(), $target->id, $request->string('date')->value(), $this->actorId()), $bag);

        return $this->done('Penugasan PIC diakhiri.');
    }

    /** Lokasi di yayasan aktif (filter otomatis); tidak ada → 404. */
    private function location(string $id): Location
    {
        $location = Str::isUuid($id) ? Location::query()->find($id) : null;

        if (! $location instanceof Location) {
            abort(404);
        }

        return $location;
    }

    private function managed(string $id): Location
    {
        $location = $this->location($id);
        Gate::authorize(InventoryAccess::MANAGE, $location);

        return $location;
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'organization_id.required' => 'Pilih lembaga pemilik.',
            'level.required' => 'Pilih tingkat lokasi.',
            'code.required' => 'Kode wajib diisi.',
            'name.required' => 'Nama wajib diisi.',
            'name.max' => 'Nama paling panjang '.ManageLocations::NAME_MAX_LENGTH.' karakter.',
            'room_type.enum' => 'Pilih jenis ruang.',
        ];
    }
}
