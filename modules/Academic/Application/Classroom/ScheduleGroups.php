<?php

namespace Modules\Academic\Application\Classroom;

use Illuminate\Support\Facades\DB;

/**
 * Bantuan jadwal gabungan (PRD-002 §25, AC-12): beberapa kelas mengikuti satu pelajaran di satu tempat &
 * waktu. Anggota gabungan = baris `ac_schedule_entries` dengan `schedule_group_id` yang sama.
 */
final class ScheduleGroups
{
    /** Paling banyak kelas dalam satu gabungan [ASUMSI]. */
    public const MAX_CLASSES = 12;

    /**
     * Gabungan yang tinggal satu baris (mis. karena mapel dilepas atau kelas dihapus) menjadi jadwal biasa.
     */
    public function dissolveSingles(string $tenantId): void
    {
        DB::table('ac_schedule_entries')
            ->where('tenant_id', $tenantId)
            ->whereIn('schedule_group_id', fn ($query) => $query->from('ac_schedule_entries')
                ->select('schedule_group_id')
                ->where('tenant_id', $tenantId)
                ->whereNotNull('schedule_group_id')
                ->groupBy('schedule_group_id')
                ->havingRaw('count(*) = 1'))
            ->update(['schedule_group_id' => null, 'updated_at' => now()]);
    }

    /**
     * Mapel kelas yang terhubung lewat jadwal gabungan dengan mapel kelas ini (termasuk dirinya), mis.
     * Aswaja 9A digabung dengan Aswaja 9B, dan Aswaja 9B digabung lagi dengan 9C → ketiganya.
     * Pengampu mapel-mapel ini harus sama.
     *
     * @return list<string>
     */
    public function linkedClassSubjectIds(string $classSubjectId): array
    {
        $found = [$classSubjectId => true];
        $queue = [$classSubjectId];

        while ($queue !== []) {
            $groupIds = DB::table('ac_schedule_entries')
                ->whereIn('class_subject_id', $queue)
                ->whereNotNull('schedule_group_id')
                ->distinct()
                ->pluck('schedule_group_id')
                ->all();

            if ($groupIds === []) {
                break;
            }

            $queue = [];

            foreach (DB::table('ac_schedule_entries')->whereIn('schedule_group_id', $groupIds)->distinct()->pluck('class_subject_id') as $id) {
                $id = (string) $id;

                if (! isset($found[$id])) {
                    $found[$id] = true;
                    $queue[] = $id;
                }
            }
        }

        return array_keys($found);
    }

    /**
     * Nama kelas anggota tiap gabungan, urut tingkat lalu nama.
     *
     * @param  list<string>  $groupIds
     * @return array<string, list<array{class_id: string, class_name: string}>>
     */
    public function members(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        $result = [];

        $rows = DB::table('ac_schedule_entries as e')
            ->join('ac_classes as c', 'c.id', '=', 'e.class_id')
            ->whereIn('e.schedule_group_id', $groupIds)
            ->orderBy('c.grade')
            ->orderByRaw('lower(c.name)')
            ->get(['e.schedule_group_id', 'c.id', 'c.name']);

        foreach ($rows as $row) {
            $result[(string) $row->schedule_group_id][] = ['class_id' => (string) $row->id, 'class_name' => (string) $row->name];
        }

        return $result;
    }
}
