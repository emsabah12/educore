<?php

namespace Modules\Inventory\Application\Import;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\Import\ImportCell;
use Modules\Core\Support\Import\ImportFileException;
use Modules\HR\Contracts\ActiveEmployees;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;

/**
 * Impor lokasi & PIC ruangan (PRD-013 §19, OD-IV-65 s.d. OD-IV-68). Satu baris = satu ruangan; gedung & lantai yang
 * belum ada dibuat dari kolomnya. Lokasi yang kodenya sudah ada di pohon lembaga pemilik dipakai apa adanya (nama/jenis
 * berbeda hanya Peringatan). PIC dicocokkan lewat nomor induk atau nama pegawai aktif; ruangan yang sudah ber-PIC lain
 * mendapat Peringatan lalu PIC-nya diganti saat disimpan.
 *
 * Pratinjau tidak menulis apa pun. Simpan memeriksa ulang, lalu membuat lokasi dan menugaskan PIC dalam satu transaksi
 * dengan aturan form (§5.2, §5.3) — hanya bila tidak ada baris Salah (semua atau tidak).
 *
 * @phpstan-type RawRow array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}
 * @phpstan-type ResultRow array{line: int, path: string, room: string, type: string, pic: string, status: 'ready'|'warning'|'error', changes: list<string>, notes: list<string>}
 * @phpstan-type Summary array{buildings: int, floors: int, rooms: int, pics_assigned: int, pics_replaced: int, unchanged: int}
 * @phpstan-type ImportResult array{rows: list<ResultRow>, ready: int, warnings: int, errors: int, summary: Summary}
 * @phpstan-type Node array{id: string, parent_id: string|null, code: string, name: string, level: LocationLevel, room_type: RoomType|null, active: bool, dormitory: bool}
 * @phpstan-type NewNode array{key: string, parent_key: string|null, level: LocationLevel, code: string, name: string, room_type: RoomType|null, line: int}
 * @phpstan-type PicPlan array{membership_id: string, date: string, line: int}
 */
final class LocationImporter
{
    public function __construct(
        private readonly ActiveEmployees $employees,
        private readonly OrganizationTree $tree,
        private readonly ManageLocations $locations,
        private readonly ManageRoomPics $pics,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<RawRow>  $rows
     * @return ImportResult
     */
    public function preview(string $tenantId, Organization $owner, array $rows): array
    {
        return $this->check($tenantId, $owner, $rows)['result'];
    }

    /**
     * Simpan semua baris; bila ada baris Salah, tidak ada yang disimpan dan hasil pemeriksaan dikembalikan.
     *
     * @param  list<RawRow>  $rows
     * @return ImportResult
     *
     * @throws ImportFileException data berubah sejak pratinjau sehingga satu baris ditolak saat disimpan
     */
    public function save(string $tenantId, Organization $owner, array $rows, string $actorId): array
    {
        ['result' => $result, 'nodes' => $nodes, 'pics' => $pics] = $this->check($tenantId, $owner, $rows);

        if ($result['errors'] > 0 || $result['rows'] === []) {
            return $result;
        }

        $line = 0;

        try {
            DB::transaction(function () use ($tenantId, $owner, $nodes, $pics, $result, $actorId, &$line): void {
                /** @var array<string, string> $created kunci simpul baru → id */
                $created = [];

                foreach ($nodes as $node) {
                    $line = $node['line'];
                    $parentId = $node['parent_key'] === null ? null : ($created[$node['parent_key']] ?? $node['parent_key']);
                    $location = $this->locations->create($tenantId, $owner->id, $parentId, $node['level'], $node['code'], $node['name'], $node['room_type'], audit: false);
                    $created[$node['key']] = $location->id;
                }

                foreach ($pics as $roomKey => $pic) {
                    $line = $pic['line'];
                    $this->pics->assign($tenantId, $created[$roomKey] ?? $roomKey, $pic['membership_id'], $pic['date'], null, $actorId);
                }

                $this->audit->record(
                    InventoryAuditAction::LOCATIONS_IMPORTED,
                    InventoryAuditAction::SUBJECT_LOCATION,
                    null,
                    [
                        'baris' => count($result['rows']),
                        'gedung_baru' => $result['summary']['buildings'],
                        'lantai_baru' => $result['summary']['floors'],
                        'ruangan_baru' => $result['summary']['rooms'],
                        'pic_ditugaskan' => $result['summary']['pics_assigned'],
                        'pic_diganti' => $result['summary']['pics_replaced'],
                    ],
                    organizationId: $owner->id,
                    tenantId: $tenantId,
                );
            });
        } catch (InventoryException $exception) {
            throw new ImportFileException("Baris {$line}: {$exception->getMessage()} Tidak ada yang disimpan; data mungkin berubah sejak pratinjau. Muat ulang halaman lalu coba lagi.");
        }

        return $result;
    }

    /**
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, nodes: list<NewNode>, pics: array<string, PicPlan>}
     */
    private function check(string $tenantId, Organization $owner, array $rows): array
    {
        $existing = $this->existingNodes($tenantId, $owner->id);
        $activePics = $this->activePics($tenantId, $owner->id);
        [$byNumber, $byName, $placements] = $this->employeeIndex($tenantId);
        $ownerTree = array_flip(array_map('strval', $this->tree->descendantIds($tenantId, $owner->id)));
        $ownerTree[$owner->id] = true;
        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();

        $result = ['rows' => [], 'ready' => 0, 'warnings' => 0, 'errors' => 0, 'summary' => ['buildings' => 0, 'floors' => 0, 'rooms' => 0, 'pics_assigned' => 0, 'pics_replaced' => 0, 'unchanged' => 0]];
        /** @var array<string, NewNode> $planned simpul baru dari baris yang lolos, kunci "G:GA", "G:GA/L1", ... */
        $planned = [];
        /** @var array<string, array{name: string, line: int}> $newNames nama simpul baru per kunci (dari seluruh baris, untuk cek konsistensi) */
        $newNames = [];
        /** @var array<string, int> $roomLines jalur ruangan → baris pertama */
        $roomLines = [];
        /** @var array<string, array{level: LocationLevel, line: int}> $fileLevels "induk|kode" → tingkat yang dipakai file */
        $fileLevels = [];
        /** @var array<string, PicPlan> $picPlans kunci/id ruangan → PIC */
        $picPlans = [];

        foreach ($rows as $row) {
            $text = fn (string $key): ?string => ImportCell::text($row['values'][$key] ?? null);
            $display = [
                'line' => $row['line'],
                'path' => '',
                'room' => (string) ($text(LocationImportColumns::ROOM_NAME) ?? ''),
                'type' => (string) ($text(LocationImportColumns::ROOM_TYPE) ?? ''),
                'pic' => (string) ($text(LocationImportColumns::PIC) ?? ''),
            ];
            $errors = [];
            $notes = [];
            $changes = [];

            // --- kode ---
            $codes = [];

            foreach (['building' => LocationImportColumns::BUILDING_CODE, 'floor' => LocationImportColumns::FLOOR_CODE, 'room' => LocationImportColumns::ROOM_CODE] as $part => $column) {
                $raw = $text($column);

                if ($raw === null) {
                    $codes[$part] = null;

                    continue;
                }

                try {
                    $codes[$part] = ManageLocations::cleanCode($raw);
                } catch (InventoryException $exception) {
                    $errors[] = "{$column}: {$exception->getMessage()}";
                    $codes[$part] = null;
                }
            }

            if ($text(LocationImportColumns::BUILDING_CODE) === null) {
                $errors[] = 'kode_gedung wajib diisi.';
            }

            if ($text(LocationImportColumns::ROOM_CODE) === null) {
                $errors[] = 'kode_ruangan wajib diisi.';
            }

            $display['path'] = implode('/', array_filter([$codes['building'], $codes['floor'], $codes['room']]));

            if ($errors !== []) {
                $this->push($result, $display, $errors, $notes, $changes);

                continue;
            }

            /** @var string $buildingCode */
            $buildingCode = $codes['building'];
            $floorCode = $codes['floor'];
            /** @var string $roomCode */
            $roomCode = $codes['room'];
            $path = $display['path'];

            if (isset($roomLines[$path])) {
                $this->push($result, $display, ["Ruangan {$path} sudah ada di baris {$roomLines[$path]}."], $notes, $changes);

                continue;
            }

            $roomLines[$path] = $row['line'];

            // --- gedung ---
            $buildingKey = 'G:'.$buildingCode;
            $building = $existing['children'][''][$buildingCode] ?? null;
            $buildingName = $text(LocationImportColumns::BUILDING_NAME);
            $levels = [];

            if ($building !== null) {
                $this->checkExisting($building, LocationLevel::Building, $buildingName, null, 'Gedung', $errors, $notes);
            } else {
                $this->checkNewName($buildingKey, $buildingName, LocationImportColumns::BUILDING_NAME, "Gedung {$buildingCode}", $row['line'], $newNames, $errors);
            }

            // --- lantai ---
            $floor = null;
            $floorKey = null;

            if ($floorCode !== null) {
                $floorKey = $buildingKey.'/'.$floorCode;
                $floorName = $text(LocationImportColumns::FLOOR_NAME);
                $floor = $building === null ? null : ($existing['children'][$building['id']][$floorCode] ?? null);

                if ($floor !== null) {
                    $this->checkExisting($floor, LocationLevel::Floor, $floorName, null, "Kode {$floorCode} di gedung {$buildingCode}", $errors, $notes);
                } else {
                    $this->checkNewName($floorKey, $floorName, LocationImportColumns::FLOOR_NAME, "Lantai {$buildingCode}/{$floorCode}", $row['line'], $newNames, $errors);
                }

                $levels[] = [$buildingKey.'|'.$floorCode, LocationLevel::Floor, "Kode {$floorCode} di gedung {$buildingCode}"];
            }

            // --- ruangan ---
            $parentKey = $floorKey ?? $buildingKey;
            $parentNode = $floorCode === null ? $building : $floor;
            $room = $parentNode === null ? null : ($existing['children'][$parentNode['id']][$roomCode] ?? null);
            $roomName = $text(LocationImportColumns::ROOM_NAME);
            $typeText = $text(LocationImportColumns::ROOM_TYPE);
            $roomType = $typeText === null ? null : self::roomType($typeText);

            if ($typeText !== null && $roomType === null) {
                $errors[] = "Jenis ruang \"{$typeText}\" tidak dikenal. Pilih: Kelas, Kantor, Lab, Bengkel, Perpustakaan, Gudang, Kamar, Aula, Ibadah, atau Lainnya.";
            }

            if ($room !== null) {
                $this->checkExisting($room, LocationLevel::Room, $roomName, $roomType, "Kode {$roomCode} di {$parentKey}", $errors, $notes);
            } else {
                if ($roomName === null) {
                    $errors[] = "nama_ruangan wajib diisi karena ruangan {$path} belum ada.";
                } else {
                    try {
                        $roomName = ManageLocations::cleanName($roomName);
                    } catch (InventoryException $exception) {
                        $errors[] = "nama_ruangan: {$exception->getMessage()}";
                    }
                }

                if ($typeText === null) {
                    $errors[] = "jenis_ruang wajib diisi karena ruangan {$path} belum ada.";
                }

                if ($building !== null && $building['dormitory']) {
                    $errors[] = "Gedung {$buildingCode} tertaut asrama. Kamar asrama dibuat lewat menu Asrama lalu tombol Dari asrama, bukan lewat impor.";
                }
            }

            $levels[] = [$parentKey.'|'.$roomCode, LocationLevel::Room, "Kode {$roomCode} di {$parentKey}"];

            // Kode yang sama dipakai tingkat berbeda oleh baris lain di file (mis. L1 sebagai lantai & sebagai ruangan).
            foreach ($levels as [$levelKey, $level, $label]) {
                $seen = $fileLevels[$levelKey] ?? null;

                if ($seen !== null && $seen['level'] !== $level) {
                    $errors[] = "{$label} dipakai sebagai {$seen['level']->label()} di baris {$seen['line']} dan sebagai {$level->label()} di baris ini.";
                }
            }

            // --- PIC ---
            $picText = $text(LocationImportColumns::PIC);
            $picDate = null;
            $membership = null;

            if ($picText !== null) {
                $match = self::matchEmployee($picText, $byNumber, $byName);

                if (is_string($match)) {
                    $errors[] = $match;
                } else {
                    $membership = $match['membership_id'];
                    $display['pic'] = $match['name'];

                    if (array_intersect($placements[$membership] ?? [], array_keys($ownerTree)) === []) {
                        $notes[] = "{$match['name']} tidak ditempatkan di {$owner->name}; tetap boleh menjadi PIC.";
                    }
                }

                $dateRaw = $row['values'][LocationImportColumns::PIC_START] ?? null;
                $date = ImportCell::date($dateRaw);

                if ($date === false) {
                    $errors[] = 'pic_mulai tidak terbaca. Pakai format YYYY-MM-DD.';
                } else {
                    $picDate = $date ?? $today->toDateString();
                    $day = CarbonImmutable::createFromFormat('!Y-m-d', $picDate);

                    if ($day instanceof CarbonImmutable && $day->gt($today)) {
                        $errors[] = 'pic_mulai tidak boleh di masa depan.';
                    } elseif ($day instanceof CarbonImmutable && $day->lt($today->subDays(ManageRoomPics::BACKDATE_DAYS))) {
                        $errors[] = 'pic_mulai paling jauh 1 tahun ke belakang.';
                    }
                }
            } elseif (! ImportCell::isEmpty($row['values'][LocationImportColumns::PIC_START] ?? null)) {
                $notes[] = 'pic_mulai diabaikan karena kolom pic kosong.';
            }

            $current = $room === null ? null : ($activePics[$room['id']] ?? null);
            $picAction = 'none';

            if ($membership !== null && $picDate !== null) {
                if ($current !== null && $current['membership_id'] === $membership) {
                    $picAction = 'none';
                } elseif ($current !== null) {
                    if ($picDate < $current['start_on']) {
                        $errors[] = 'pic_mulai tidak boleh sebelum PIC sekarang mulai ('.CarbonImmutable::parse($current['start_on'])->format('d/m/Y').').';
                    } else {
                        $picAction = 'replace';
                        $notes[] = "PIC sekarang ({$current['name']}) diakhiri dan diganti {$display['pic']}.";
                    }
                } else {
                    $picAction = 'assign';
                }
            }

            if ($errors !== []) {
                $this->push($result, $display, $errors, $notes, $changes);

                continue;
            }

            // Baris lolos: catat simpul baru (sekali per kunci) dan tingkat kode yang dipakai.
            foreach ($levels as [$levelKey, $level]) {
                $fileLevels[$levelKey] ??= ['level' => $level, 'line' => $row['line']];
            }

            if ($building === null && ! isset($planned[$buildingKey])) {
                $planned[$buildingKey] = ['key' => $buildingKey, 'parent_key' => null, 'level' => LocationLevel::Building, 'code' => $buildingCode, 'name' => $newNames[$buildingKey]['name'], 'room_type' => null, 'line' => $row['line']];
                $result['summary']['buildings']++;
                $changes[] = "Gedung baru {$buildingCode}";
            }

            if ($floorKey !== null && $floor === null && ! isset($planned[$floorKey])) {
                $planned[$floorKey] = ['key' => $floorKey, 'parent_key' => $building['id'] ?? $buildingKey, 'level' => LocationLevel::Floor, 'code' => (string) $floorCode, 'name' => $newNames[$floorKey]['name'], 'room_type' => null, 'line' => $row['line']];
                $result['summary']['floors']++;
                $changes[] = "Lantai baru {$floorCode}";
            }

            $roomKey = $room['id'] ?? $parentKey.'/'.$roomCode;

            if ($room === null) {
                $planned[$roomKey] = ['key' => $roomKey, 'parent_key' => $parentNode['id'] ?? $parentKey, 'level' => LocationLevel::Room, 'code' => $roomCode, 'name' => (string) $roomName, 'room_type' => $roomType, 'line' => $row['line']];
                $result['summary']['rooms']++;
                $changes[] = 'Ruangan baru';
            }

            if ($picAction !== 'none') {
                $picPlans[$roomKey] = ['membership_id' => $membership, 'date' => $picDate, 'line' => $row['line']];
                $result['summary'][$picAction === 'replace' ? 'pics_replaced' : 'pics_assigned']++;
                $changes[] = $picAction === 'replace' ? 'PIC diganti' : 'PIC ditugaskan';
            }

            if ($room !== null) {
                $display['room'] = $room['name'];
                $display['type'] = $room['room_type']?->label() ?? '';
            } elseif ($roomType !== null) {
                $display['type'] = $roomType->label();
            }

            if ($changes === []) {
                $result['summary']['unchanged']++;
                $changes[] = 'Tanpa perubahan';
            }

            $this->push($result, $display, [], $notes, $changes);
        }

        return ['result' => $result, 'nodes' => array_values($planned), 'pics' => $picPlans];
    }

    /**
     * @param  ImportResult  $result
     * @param  array{line: int, path: string, room: string, type: string, pic: string}  $display
     * @param  list<string>  $errors
     * @param  list<string>  $notes
     * @param  list<string>  $changes
     */
    private function push(array &$result, array $display, array $errors, array $notes, array $changes): void
    {
        $status = $errors !== [] ? 'error' : ($notes !== [] ? 'warning' : 'ready');
        $result['rows'][] = $display + ['status' => $status, 'changes' => $errors !== [] ? [] : $changes, 'notes' => $errors !== [] ? $errors : $notes];
        $result[match ($status) {
            'error' => 'errors',
            'warning' => 'warnings',
            'ready' => 'ready',
        }]++;
    }

    /**
     * Lokasi yang sudah ada: tingkat harus cocok dan aktif; nama/jenis berbeda hanya Peringatan (OD-IV-66).
     *
     * @param  Node  $node
     * @param  list<string>  $errors
     * @param  list<string>  $notes
     */
    private function checkExisting(array $node, LocationLevel $level, ?string $name, ?RoomType $roomType, string $label, array &$errors, array &$notes): void
    {
        if ($node['level'] !== $level) {
            $errors[] = "{$label} sudah dipakai sebagai {$node['level']->label()}, bukan {$level->label()}.";

            return;
        }

        if (! $node['active']) {
            $errors[] = "{$node['level']->label()} {$node['code']} ({$node['name']}) nonaktif. Aktifkan dulu di Lokasi & PIC ruangan.";

            return;
        }

        if ($name !== null && mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name))) !== mb_strtolower($node['name'])) {
            $notes[] = "{$node['level']->label()} {$node['code']} sudah ada dengan nama \"{$node['name']}\"; nama di file tidak dipakai.";
        }

        if ($roomType !== null && $node['room_type'] !== null && $roomType !== $node['room_type']) {
            $notes[] = "Ruangan {$node['code']} sudah berjenis {$node['room_type']->label()}; jenis di file tidak dipakai.";
        }
    }

    /**
     * Gedung/lantai baru: nama wajib dan sama di semua baris file yang menyebutnya.
     *
     * @param  array<string, array{name: string, line: int}>  $newNames
     * @param  list<string>  $errors
     */
    private function checkNewName(string $key, ?string $name, string $column, string $label, int $line, array &$newNames, array &$errors): void
    {
        if ($name === null) {
            if (! isset($newNames[$key])) {
                $errors[] = "{$column} wajib diisi karena {$label} belum ada.";
            }

            return;
        }

        try {
            $name = ManageLocations::cleanName($name);
        } catch (InventoryException $exception) {
            $errors[] = "{$column}: {$exception->getMessage()}";

            return;
        }

        $seen = $newNames[$key] ?? null;

        if ($seen === null) {
            $newNames[$key] = ['name' => $name, 'line' => $line];
        } elseif (mb_strtolower($seen['name']) !== mb_strtolower($name)) {
            $errors[] = "{$label} ditulis \"{$name}\", padahal di baris {$seen['line']} \"{$seen['name']}\". Samakan namanya.";
        }
    }

    /**
     * Simpul pohon lokasi milik lembaga pemilik ini saja (bukan induknya), dikelompokkan per induk & kode.
     *
     * @return array{children: array<string, array<string, Node>>}
     */
    private function existingNodes(string $tenantId, string $organizationId): array
    {
        $children = [];

        foreach (DB::table('inv_locations')
            ->where('tenant_id', $tenantId)
            ->where('organization_id', $organizationId)
            ->get(['id', 'parent_id', 'code', 'name', 'level', 'room_type', 'is_active', 'dormitory_building_id']) as $row) {
            $children[$row->parent_id === null ? '' : (string) $row->parent_id][mb_strtoupper((string) $row->code)] = [
                'id' => (string) $row->id,
                'parent_id' => $row->parent_id === null ? null : (string) $row->parent_id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'level' => LocationLevel::from((string) $row->level),
                'room_type' => $row->room_type === null ? null : RoomType::from((string) $row->room_type),
                'active' => (bool) $row->is_active,
                'dormitory' => $row->dormitory_building_id !== null,
            ];
        }

        return ['children' => $children];
    }

    /**
     * PIC aktif ruangan milik lembaga ini, dengan nama untuk pesan.
     *
     * @return array<string, array{membership_id: string, start_on: string, name: string}>
     */
    private function activePics(string $tenantId, string $organizationId): array
    {
        $pics = [];

        foreach (DB::table('inv_room_pics as rp')
            ->join('memberships as m', 'm.id', '=', 'rp.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('rp.tenant_id', $tenantId)
            ->where('rp.organization_id', $organizationId)
            ->whereNull('rp.end_on')
            ->get(['rp.location_id', 'rp.membership_id', 'rp.start_on', 'p.name']) as $row) {
            $pics[(string) $row->location_id] = [
                'membership_id' => (string) $row->membership_id,
                'start_on' => substr((string) $row->start_on, 0, 10),
                'name' => (string) $row->name,
            ];
        }

        return $pics;
    }

    /**
     * Indeks pegawai aktif per nomor induk & nama (huruf kecil, spasi dirapikan), dan lembaga penempatannya.
     *
     * @return array{0: array<string, list<array{membership_id: string, name: string}>>, 1: array<string, list<array{membership_id: string, name: string}>>, 2: array<string, list<string>>}
     */
    private function employeeIndex(string $tenantId): array
    {
        $byNumber = [];
        $byName = [];
        $placements = [];

        foreach ($this->employees->lookupInTenant($tenantId) as $employee) {
            $entry = ['membership_id' => $employee['membership_id'], 'name' => $employee['name']];

            if ($employee['number'] !== null && trim($employee['number']) !== '') {
                $byNumber[mb_strtoupper(trim($employee['number']))][] = $entry;
            }

            $byName[self::nameKey($employee['name'])][] = $entry;
            $placements[$employee['membership_id']] = $employee['organization_ids'];
        }

        return [$byNumber, $byName, $placements];
    }

    /**
     * Nomor induk dulu, lalu nama (OD-IV-68). Pesan salah bila tidak ada atau lebih dari satu.
     *
     * @param  array<string, list<array{membership_id: string, name: string}>>  $byNumber
     * @param  array<string, list<array{membership_id: string, name: string}>>  $byName
     * @return array{membership_id: string, name: string}|string
     */
    private static function matchEmployee(string $value, array $byNumber, array $byName): array|string
    {
        $numberMatches = $byNumber[mb_strtoupper(trim($value))] ?? [];

        if (count($numberMatches) === 1) {
            return $numberMatches[0];
        }

        $nameMatches = $byName[self::nameKey($value)] ?? [];

        if (count($nameMatches) === 1 && $numberMatches === []) {
            return $nameMatches[0];
        }

        if (count($nameMatches) > 1 || count($numberMatches) > 1) {
            return "PIC \"{$value}\" cocok dengan lebih dari satu pegawai. Isi nomor induk pegawainya.";
        }

        return "PIC \"{$value}\" tidak ditemukan di pegawai aktif. Periksa nomor induk atau nama lengkapnya.";
    }

    private static function nameKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    /** Kode (KELAS) atau sebutan (Kelas, Laboratorium, Kamar asrama, ...), tanpa membedakan huruf besar/kecil. */
    public static function roomType(string $value): ?RoomType
    {
        $key = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));

        foreach (RoomType::cases() as $case) {
            if ($key === mb_strtolower($case->value) || $key === mb_strtolower($case->label())) {
                return $case;
            }
        }

        return match ($key) {
            'kamar' => RoomType::Bedroom,
            'masjid', 'musala', 'musholla', 'mushola' => RoomType::Worship,
            default => null,
        };
    }
}
