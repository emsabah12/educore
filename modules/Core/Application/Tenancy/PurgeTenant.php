<?php

namespace Modules\Core\Application\Tenancy;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Menghapus PERMANEN seluruh data satu yayasan (tenant) dari database, tanpa menyentuh yayasan lain.
 * Hanya dipakai lewat `php artisan educore:purge-tenant` (docs/operations/HAPUS-YAYASAN.md).
 *
 * Cara kerja (PostgreSQL):
 * - Tabel & foreign key dibaca dari katalog database, sehingga tabel modul baru ikut terhapus tanpa diubah di sini
 *   (Core tidak perlu mengenal tabel modul lain, ADR-001). Tabel yang tidak punya `tenant_id`, bukan tabel global,
 *   dan tidak menempel ke tabel ber-`tenant_id` → ditolak sebelum menghapus apa pun.
 * - Urutan hapus: tabel anak dulu (urutan topologis foreign key yang memblokir); foreign key ke diri sendiri
 *   dihapus mulai baris daun. Foreign key DEFERRABLE ditunda dan diperiksa sebelum selesai.
 * - Trigger buatan aplikasi (audit append-only, antrean jurnal, kunci periode, dll.) dimatikan SEMENTARA di dalam
 *   transaksi pemanggil, lalu dinyalakan lagi. Bila transaksi dibatalkan, semuanya kembali seperti semula.
 * - Orang & akun login yang hanya dipakai yayasan ini ikut dihapus; yang masih menjadi anggota yayasan lain,
 *   masih dirujuk data lain, atau superadmin tetap ada.
 *
 * Wajib dipanggil di dalam transaksi yang dikelola pemanggil (agar hasil bisa ditampilkan lalu dibatalkan).
 */
final class PurgeTenant
{
    /** Tabel tanpa `tenant_id` milik platform/framework; tidak dihapus per yayasan (orang & akun ditangani terpisah). */
    public const GLOBAL_TABLES = [
        'tenants', 'persons', 'users', 'person_identifiers', 'permissions', 'roles', 'role_permission',
        'sessions', 'password_reset_tokens', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'migrations', 'email_notification_opt_outs', 'push_subscriptions',
    ];

    /** Batas putaran hapus-daun untuk tabel yang merujuk dirinya sendiri (kedalaman pohon). */
    private const MAX_LEAF_ROUNDS = 100;

    /**
     * Susun rencana hapus dari katalog database. Tidak mengubah apa pun.
     *
     * @return list<list<PurgeStep>> kelompok langkah, berurutan
     *
     * @throws TenantPurgeBlocked
     */
    public function plan(): array
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new TenantPurgeBlocked('Hapus yayasan hanya didukung di PostgreSQL.');
        }

        $tables = $this->tables();
        $links = $this->links();
        $tenantTables = array_keys(array_filter($tables));

        $steps = [];
        $unknown = [];

        foreach ($tables as $table => $hasTenantColumn) {
            if (in_array($table, self::GLOBAL_TABLES, true)) {
                continue;
            }

            $selfLinks = array_values(array_filter($links, fn (PurgeLink $link): bool => $link->child === $table && $link->parent === $table && $link->blocking));

            if ($hasTenantColumn) {
                $steps[$table] = new PurgeStep($table, true, [], $selfLinks);

                continue;
            }

            $parentLinks = array_values(array_filter(
                $links,
                fn (PurgeLink $link): bool => $link->child === $table && in_array($link->parent, $tenantTables, true),
            ));

            if ($parentLinks === []) {
                $unknown[] = $table;

                continue;
            }

            $steps[$table] = new PurgeStep($table, false, $parentLinks, $selfLinks);
        }

        if ($unknown !== []) {
            sort($unknown);

            throw new TenantPurgeBlocked('Ada tabel tanpa tenant_id yang tidak dikenali, sehingga tidak jelas apakah datanya milik yayasan: '
                .implode(', ', $unknown).'. Tidak ada yang dihapus. Tabel itu perlu ditambahkan ke aturan pembersihan dulu.');
        }

        return $this->order($steps, $links);
    }

    /**
     * Hapus semua data yayasan sesuai rencana. Harus di dalam transaksi pemanggil.
     *
     * @param  list<list<PurgeStep>>  $groups  hasil {@see plan()}
     */
    public function execute(string $tenantId, array $groups): PurgeResult
    {
        $result = new PurgeResult;
        $links = $this->links();
        $steps = array_merge(...$groups);
        $stepTables = array_map(fn (PurgeStep $step): string => $step->table, $steps);

        // Selesaikan dulu pemeriksaan tertunda (mis. trigger keseimbangan jurnal) agar trigger boleh dimatikan.
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $triggers = $this->enabledTriggers([...$stepTables, ...self::GLOBAL_TABLES]);
        $this->toggleTriggers($triggers, false);

        $this->collectPersonCandidates($tenantId, $steps, $links);

        foreach ($groups as $group) {
            if (count($group) === 1) {
                $result->add($group[0]->table, $this->deleteStep($tenantId, $group[0]));

                continue;
            }

            foreach ($this->deleteTogether($tenantId, $group) as $table => $count) {
                $result->add($table, $count);
            }
        }

        $this->deleteOrphanAccounts($links, $result);
        $result->add('tenants', DB::delete('DELETE FROM "tenants" WHERE "id" = ?', [$tenantId]));

        // Foreign key DEFERRABLE diperiksa sekarang, supaya pelanggaran muncul sebelum hasil ditampilkan.
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->toggleTriggers($triggers, true);

        return $result;
    }

    /**
     * @return array<string, bool> tabel => punya kolom tenant_id
     */
    private function tables(): array
    {
        /** @var list<stdClass> $rows */
        $rows = DB::select(<<<'SQL'
            SELECT c.relname AS name,
                   EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped) AS has_tenant
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p') AND NOT c.relispartition
            ORDER BY c.relname
            SQL);

        $tables = [];

        foreach ($rows as $row) {
            $tables[(string) $row->name] = $this->isTrue($row->has_tenant);
        }

        return $tables;
    }

    /**
     * @return list<PurgeLink>
     */
    private function links(): array
    {
        /** @var list<stdClass> $rows */
        $rows = DB::select(<<<'SQL'
            SELECT ch.relname AS child, pa.relname AS parent,
                   (SELECT string_agg(a.attname, ',' ORDER BY k.ord) FROM unnest(c.conkey) WITH ORDINALITY AS k(attnum, ord)
                        JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum) AS child_columns,
                   (SELECT string_agg(a.attname, ',' ORDER BY k.ord) FROM unnest(c.confkey) WITH ORDINALITY AS k(attnum, ord)
                        JOIN pg_attribute a ON a.attrelid = c.confrelid AND a.attnum = k.attnum) AS parent_columns,
                   c.confdeltype AS on_delete, c.condeferrable AS is_deferrable
            FROM pg_constraint c
            JOIN pg_class ch ON ch.oid = c.conrelid
            JOIN pg_class pa ON pa.oid = c.confrelid
            JOIN pg_namespace n ON n.oid = ch.relnamespace
            WHERE c.contype = 'f' AND n.nspname = current_schema()
            ORDER BY ch.relname, c.conname
            SQL);

        $links = [];

        foreach ($rows as $row) {
            $onDelete = (string) $row->on_delete;

            $links[] = new PurgeLink(
                (string) $row->child,
                (string) $row->parent,
                explode(',', (string) $row->child_columns),
                explode(',', (string) $row->parent_columns),
                in_array($onDelete, ['a', 'r'], true) && ! $this->isTrue($row->is_deferrable),
                $onDelete === 'c',
            );
        }

        return $links;
    }

    /**
     * Urutan hapus: tabel yang masih dirujuk (foreign key yang memblokir) dihapus sesudah perujuknya. Tabel anak tanpa
     * tenant_id selalu dihapus sebelum induknya (barisnya dipilih lewat induk). Tabel yang saling merujuk (mis. penempatan
     * ↔ pengajuan kelebihan muatan) menjadi satu kelompok yang dihapus dalam SATU perintah, sehingga PostgreSQL memeriksa
     * foreign key-nya sesudah kedua sisi terhapus.
     *
     * @param  array<string, PurgeStep>  $steps
     * @param  list<PurgeLink>  $links
     * @return list<list<PurgeStep>>
     */
    private function order(array $steps, array $links): array
    {
        /** @var array<string, array<string, true>> $referencedBy induk => [anak => true] */
        $referencedBy = [];

        foreach ($links as $link) {
            if ($link->child === $link->parent || ! isset($steps[$link->child], $steps[$link->parent])) {
                continue;
            }

            if ($link->blocking || ! $steps[$link->child]->hasTenantColumn) {
                $referencedBy[$link->parent][$link->child] = true;
            }
        }

        $groupOf = $this->components(array_keys($steps), $referencedBy);
        /** @var array<int, list<string>> $members */
        $members = [];

        foreach ($groupOf as $table => $group) {
            $members[$group][] = $table;
        }

        foreach ($members as $group => $tables) {
            sort($tables);
            $members[$group] = $tables;
        }

        $remaining = $members;
        $ordered = [];

        while ($remaining !== []) {
            $ready = [];

            foreach ($remaining as $group => $tables) {
                $blocked = false;

                foreach ($tables as $table) {
                    foreach (array_keys($referencedBy[$table] ?? []) as $child) {
                        if ($groupOf[$child] !== $group && isset($remaining[$groupOf[$child]])) {
                            $blocked = true;
                        }
                    }
                }

                if (! $blocked) {
                    $ready[] = $group;
                }
            }

            // Urutan tetap (bukan urutan hash): menurut nama tabel anggota kelompok.
            usort($ready, fn (int $a, int $b): int => strcmp(implode(',', $members[$a]), implode(',', $members[$b])));

            foreach ($ready as $group) {
                $ordered[] = array_map(fn (string $table): PurgeStep => $steps[$table], $members[$group]);
                unset($remaining[$group]);
            }
        }

        return $ordered;
    }

    /**
     * Komponen terhubung kuat (Tarjan): tabel yang saling merujuk berada di kelompok yang sama.
     *
     * @param  list<string>  $tables
     * @param  array<string, array<string, true>>  $edges  induk => [anak => true]
     * @return array<string, int> tabel => nomor kelompok
     */
    private function components(array $tables, array $edges): array
    {
        $index = 0;
        $group = 0;
        /** @var array<string, int> $indexes */
        $indexes = [];
        /** @var array<string, int> $lowlinks */
        $lowlinks = [];
        /** @var array<string, true> $onStack */
        $onStack = [];
        /** @var list<string> $stack */
        $stack = [];
        /** @var array<string, int> $groupOf */
        $groupOf = [];

        $visit = function (string $table) use (&$visit, &$index, &$group, &$indexes, &$lowlinks, &$onStack, &$stack, &$groupOf, $edges): void {
            $indexes[$table] = $lowlinks[$table] = $index++;
            $stack[] = $table;
            $onStack[$table] = true;

            foreach (array_keys($edges[$table] ?? []) as $next) {
                if (! isset($indexes[$next])) {
                    $visit($next);
                    $lowlinks[$table] = min($lowlinks[$table], $lowlinks[$next]);
                } elseif (isset($onStack[$next])) {
                    $lowlinks[$table] = min($lowlinks[$table], $indexes[$next]);
                }
            }

            if ($lowlinks[$table] === $indexes[$table]) {
                do {
                    $member = (string) array_pop($stack);
                    unset($onStack[$member]);
                    $groupOf[$member] = $group;
                } while ($member !== $table);

                $group++;
            }
        };

        foreach ($tables as $table) {
            if (! isset($indexes[$table])) {
                $visit($table);
            }
        }

        return $groupOf;
    }

    /**
     * @param  list<string>  $tables
     * @return list<array{table: string, trigger: string}>
     */
    private function enabledTriggers(array $tables): array
    {
        /** @var list<stdClass> $rows */
        $rows = DB::select(<<<'SQL'
            SELECT c.relname AS table_name, t.tgname AS trigger_name
            FROM pg_trigger t
            JOIN pg_class c ON c.oid = t.tgrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE NOT t.tgisinternal AND t.tgenabled <> 'D' AND n.nspname = current_schema()
            ORDER BY c.relname, t.tgname
            SQL);

        $triggers = [];

        foreach ($rows as $row) {
            if (in_array((string) $row->table_name, $tables, true)) {
                $triggers[] = ['table' => (string) $row->table_name, 'trigger' => (string) $row->trigger_name];
            }
        }

        return $triggers;
    }

    /**
     * @param  list<array{table: string, trigger: string}>  $triggers
     */
    private function toggleTriggers(array $triggers, bool $enable): void
    {
        foreach ($triggers as $trigger) {
            DB::statement(sprintf(
                'ALTER TABLE %s %s TRIGGER %s',
                $this->quote($trigger['table']),
                $enable ? 'ENABLE' : 'DISABLE',
                $this->quote($trigger['trigger']),
            ));
        }
    }

    /**
     * Catat orang yang dirujuk data yayasan ini, sebelum datanya hilang (calon orang "yatim").
     *
     * @param  list<PurgeStep>  $steps
     * @param  list<PurgeLink>  $links
     */
    private function collectPersonCandidates(string $tenantId, array $steps, array $links): void
    {
        DB::statement('DROP TABLE IF EXISTS purge_person_candidates');
        DB::statement('CREATE TEMPORARY TABLE purge_person_candidates (id uuid PRIMARY KEY) ON COMMIT DROP');

        $tenantTables = array_map(fn (PurgeStep $step): string => $step->table, array_filter($steps, fn (PurgeStep $step): bool => $step->hasTenantColumn));

        foreach ($links as $link) {
            $index = array_search('id', $link->parentColumns, true);

            if ($link->parent !== 'persons' || ! in_array($link->child, $tenantTables, true) || $index === false) {
                continue;
            }

            $column = $this->quote($link->childColumns[$index]);

            DB::insert(sprintf(
                'INSERT INTO purge_person_candidates (id) SELECT DISTINCT %1$s FROM %2$s WHERE "tenant_id" = ? AND %1$s IS NOT NULL ON CONFLICT DO NOTHING',
                $column,
                $this->quote($link->child),
            ), [$tenantId]);
        }
    }

    private function deleteStep(string $tenantId, PurgeStep $step): int
    {
        [$condition, $bindings] = $this->condition($tenantId, $step, 'x');
        $table = $this->quote($step->table);

        if ($step->selfLinks === []) {
            return DB::delete("DELETE FROM {$table} AS x WHERE {$condition}", $bindings);
        }

        // Merujuk diri sendiri (mis. pohon induk–anak): hapus baris yang tidak lagi dirujuk, berulang sampai habis.
        $notReferenced = implode(' AND ', array_map(fn (PurgeLink $link): string => sprintf(
            'NOT EXISTS (SELECT 1 FROM %s y WHERE (%s) = (%s))',
            $table,
            $this->columns('y', $link->childColumns),
            $this->columns('x', $link->parentColumns),
        ), $step->selfLinks));

        $total = 0;

        for ($round = 0; $round < self::MAX_LEAF_ROUNDS; $round++) {
            $deleted = DB::delete("DELETE FROM {$table} AS x WHERE {$condition} AND {$notReferenced}", $bindings);
            $total += $deleted;

            if ($deleted === 0) {
                break;
            }
        }

        $left = DB::selectOne("SELECT count(*) AS total FROM {$table} AS x WHERE {$condition}", $bindings);

        if ($left instanceof stdClass && (int) $left->total > 0) {
            throw new TenantPurgeBlocked("Baris di tabel {$step->table} saling merujuk dan tidak bisa dihapus berurutan. Tidak ada yang dihapus.");
        }

        return $total;
    }

    /**
     * Hapus beberapa tabel yang saling merujuk dalam satu perintah (CTE), agar foreign key diperiksa sesudah semuanya terhapus.
     *
     * @param  list<PurgeStep>  $group
     * @return array<string, int>
     */
    private function deleteTogether(string $tenantId, array $group): array
    {
        $ctes = [];
        $counts = [];
        $bindings = [];

        foreach ($group as $number => $step) {
            [$condition, $stepBindings] = $this->condition($tenantId, $step, 'x');
            $ctes[] = sprintf('d%d AS (DELETE FROM %s AS x WHERE %s RETURNING 1)', $number, $this->quote($step->table), $condition);
            $counts[] = sprintf('(SELECT count(*) FROM d%1$d) AS c%1$d', $number);
            $bindings = [...$bindings, ...$stepBindings];
        }

        $row = DB::selectOne('WITH '.implode(', ', $ctes).' SELECT '.implode(', ', $counts), $bindings);
        $result = [];

        foreach ($group as $number => $step) {
            $result[$step->table] = $row instanceof stdClass ? (int) $row->{"c{$number}"} : 0;
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function condition(string $tenantId, PurgeStep $step, string $alias): array
    {
        if ($step->hasTenantColumn) {
            return ["{$alias}.\"tenant_id\" = ?", [$tenantId]];
        }

        $parts = [];
        $bindings = [];

        foreach ($step->parentLinks as $link) {
            $parts[] = sprintf(
                '(%s) IN (SELECT %s FROM %s WHERE "tenant_id" = ?)',
                $this->columns($alias, $link->childColumns),
                implode(', ', array_map(fn (string $column): string => $this->quote($column), $link->parentColumns)),
                $this->quote($link->parent),
            );
            $bindings[] = $tenantId;
        }

        return ['('.implode(' OR ', $parts).')', $bindings];
    }

    /**
     * Hapus orang (dan akunnya) yang tidak lagi dipakai siapa pun sesudah data yayasan hilang.
     * Tetap disimpan: superadmin, anggota yayasan lain, atau yang masih dirujuk data lain.
     *
     * @param  list<PurgeLink>  $links
     */
    private function deleteOrphanAccounts(array $links, PurgeResult $result): void
    {
        $conditions = ['NOT EXISTS (SELECT 1 FROM "users" u WHERE u."person_id" = p."id" AND u."is_superadmin")'];

        foreach ($links as $link) {
            if ($link->cascades || count($link->childColumns) !== 1) {
                continue;
            }

            if ($link->parent === 'persons' && $link->child !== 'users') {
                $conditions[] = sprintf('NOT EXISTS (SELECT 1 FROM %s r WHERE r.%s = p."id")', $this->quote($link->child), $this->quote($link->childColumns[0]));
            }

            if ($link->parent === 'users') {
                $conditions[] = sprintf(
                    'NOT EXISTS (SELECT 1 FROM "users" u JOIN %s r ON r.%s = u."id" WHERE u."person_id" = p."id")',
                    $this->quote($link->child),
                    $this->quote($link->childColumns[0]),
                );
            }
        }

        DB::statement('DROP TABLE IF EXISTS purge_orphan_persons');
        DB::statement('CREATE TEMPORARY TABLE purge_orphan_persons ON COMMIT DROP AS SELECT p."id" FROM purge_person_candidates p WHERE '
            .implode(' AND ', $conditions));

        $kept = DB::selectOne('SELECT count(*) AS total FROM "users" u JOIN purge_person_candidates c ON c."id" = u."person_id"
            WHERE u."person_id" NOT IN (SELECT "id" FROM purge_orphan_persons)');
        $result->keptUsers = $kept instanceof stdClass ? (int) $kept->total : 0;

        $orphanUsers = 'SELECT "id" FROM "users" WHERE "person_id" IN (SELECT "id" FROM purge_orphan_persons)';
        DB::delete("DELETE FROM \"sessions\" WHERE \"user_id\" IN ({$orphanUsers})");
        DB::delete('DELETE FROM "password_reset_tokens" WHERE "email" IN (SELECT "email" FROM "users" WHERE "person_id" IN (SELECT "id" FROM purge_orphan_persons))');
        $result->users = DB::delete('DELETE FROM "users" WHERE "person_id" IN (SELECT "id" FROM purge_orphan_persons)');
        $result->persons = DB::delete('DELETE FROM "persons" WHERE "id" IN (SELECT "id" FROM purge_orphan_persons)');
    }

    /**
     * @param  list<string>  $columns
     */
    private function columns(string $alias, array $columns): string
    {
        return implode(', ', array_map(fn (string $column): string => $alias.'.'.$this->quote($column), $columns));
    }

    private function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }

    private function isTrue(mixed $value): bool
    {
        return $value === true || $value === 't' || $value === 1 || $value === '1';
    }
}
