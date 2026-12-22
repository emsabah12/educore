<?php

namespace Modules\Finance\Application\Invoice;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Saringan lingkup tagihan (PRD-003 §25.4, FN-10b-2): **Sekolah → Kelas** dan **Asrama → Gedung → Kamar**, dibaca
 * dari `fn_invoice_scopes` yang direkam saat tagihan terbit. Kedua saringan boleh dipakai bersamaan (keduanya harus
 * cocok). Pilihan saringan diambil dari lingkup tagihan yang sedang dilihat, sehingga hanya nilai yang ada yang muncul.
 *
 * `within` (FN-10c, §25.5): bila diisi, hanya tagihan yang punya lingkup (sekolah atau pemilik asrama) di lembaga-lembaga
 * itu yang terlihat — dipakai bagi pengguna yang hanya memegang `finance.student_billing.view` di lembaga penagih.
 *
 * @phpstan-type ScopeOption array{value: string, label: string}
 * @phpstan-type ScopeOptions array{schools: list<array{value: string, label: string, classes: list<ScopeOption>}>, dormitories: list<array{value: string, label: string, buildings: list<array{value: string, label: string, rooms: list<ScopeOption>}>}>}
 */
final readonly class ScopeFilter
{
    /** Pilihan kelas untuk santri yang tercatat di sekolah itu tanpa kelas. */
    public const NO_CLASS = '-';

    public function __construct(
        public ?string $school = null,
        public ?string $class = null,
        public ?string $dormitory = null,
        public ?string $building = null,
        public ?string $room = null,
        /** @var list<string>|null */
        public ?array $within = null,
    ) {}

    /**
     * Saringan dari isian permintaan; nilai yang tidak ada di pilihan diabaikan, begitu pula tingkat bawah yang
     * induknya tidak dipilih (kelas tanpa sekolah, gedung tanpa asrama, kamar tanpa gedung).
     *
     * @param  ScopeOptions  $options
     * @param  list<string>|null  $within
     */
    public static function pick(array $options, mixed $school, mixed $class, mixed $dormitory, mixed $building, mixed $room, ?array $within = null): self
    {
        $find = function (array $list, mixed $value): ?array {
            foreach ($list as $item) {
                if (is_string($value) && $item['value'] === $value) {
                    return $item;
                }
            }

            return null;
        };

        $schoolOption = $find($options['schools'], $school);
        $classOption = $schoolOption === null ? null : $find($schoolOption['classes'], $class);
        $dormitoryOption = $find($options['dormitories'], $dormitory);
        $buildingOption = $dormitoryOption === null ? null : $find($dormitoryOption['buildings'], $building);
        $roomOption = $buildingOption === null ? null : $find($buildingOption['rooms'], $room);

        return new self(
            $schoolOption['value'] ?? null,
            $classOption['value'] ?? null,
            $dormitoryOption['value'] ?? null,
            $buildingOption['value'] ?? null,
            $roomOption['value'] ?? null,
            $within,
        );
    }

    public function isEmpty(): bool
    {
        return $this->school === null && $this->dormitory === null;
    }

    /**
     * Batasi query tagihan ke tagihan yang lingkupnya cocok.
     */
    public function apply(Builder $query, string $invoiceColumn = 'i.id'): void
    {
        if ($this->within === []) {
            $query->whereRaw('1 = 0');
        } elseif ($this->within !== null) {
            $within = $this->within;
            $query->whereExists(function (Builder $exists) use ($invoiceColumn, $within): void {
                $exists->from('fn_invoice_scopes as fw')
                    ->whereColumn('fw.invoice_id', $invoiceColumn)
                    ->whereIn('fw.organization_id', $within);
            });
        }

        if ($this->school !== null) {
            $query->whereExists(function (Builder $exists) use ($invoiceColumn): void {
                $exists->from('fn_invoice_scopes as fs')
                    ->whereColumn('fs.invoice_id', $invoiceColumn)
                    ->where('fs.kind', InvoiceScopes::SCHOOL)
                    ->where('fs.organization_id', $this->school);

                if ($this->class === self::NO_CLASS) {
                    $exists->whereNull('fs.class_id');
                } elseif ($this->class !== null) {
                    $exists->where('fs.class_id', $this->class);
                }
            });
        }

        if ($this->dormitory !== null) {
            $query->whereExists(function (Builder $exists) use ($invoiceColumn): void {
                $exists->from('fn_invoice_scopes as fd')
                    ->whereColumn('fd.invoice_id', $invoiceColumn)
                    ->where('fd.kind', InvoiceScopes::DORMITORY)
                    ->where('fd.dormitory_id', $this->dormitory);

                if ($this->building !== null) {
                    $exists->where('fd.building_id', $this->building);
                }

                if ($this->room !== null) {
                    $exists->where('fd.room_id', $this->room);
                }
            });
        }
    }

    /**
     * Teks saringan untuk judul unduhan, mis. "sekolah MTS-KRW kelas 8A, asrama Asrama Putra · Gedung A · Kamar 12".
     *
     * @param  ScopeOptions  $options
     */
    public function describe(array $options): string
    {
        $parts = [];

        foreach ($options['schools'] as $school) {
            if ($school['value'] !== $this->school) {
                continue;
            }

            $text = 'sekolah '.$school['label'];

            foreach ($school['classes'] as $class) {
                if ($class['value'] === $this->class) {
                    $text .= $class['value'] === self::NO_CLASS ? ' (tanpa kelas)' : ' kelas '.$class['label'];
                }
            }

            $parts[] = $text;
        }

        foreach ($options['dormitories'] as $dormitory) {
            if ($dormitory['value'] !== $this->dormitory) {
                continue;
            }

            $text = [$dormitory['label']];

            foreach ($dormitory['buildings'] as $building) {
                if ($building['value'] !== $this->building) {
                    continue;
                }

                $text[] = $building['label'];

                foreach ($building['rooms'] as $room) {
                    if ($room['value'] === $this->room) {
                        $text[] = 'Kamar '.$room['label'];
                    }
                }
            }

            $parts[] = 'asrama '.implode(' · ', $text);
        }

        return implode(', ', $parts);
    }

    /**
     * Pilihan saringan dari lingkup tagihan yang dipilih $invoices (query `fn_invoices` beralias `i`). Nama kelas,
     * gedung, dan kamar diambil dari yang terekam untuk id itu (bila sempat diganti, salah satunya).
     *
     * Dengan $within hanya tagihan & lingkup di lembaga-lembaga itu yang dipakai (FN-10c).
     *
     * @param  list<string>|null  $within
     * @return ScopeOptions
     */
    public static function options(string $tenantId, Builder $invoices, ?array $within = null): array
    {
        if ($within === []) {
            return ['schools' => [], 'dormitories' => []];
        }

        $invoices = clone $invoices;
        (new self(within: $within))->apply($invoices);
        $ids = $invoices->select('i.id');

        $schoolRows = DB::table('fn_invoice_scopes as s')
            ->join('organizations as o', 'o.id', '=', 's.organization_id')
            ->where('s.tenant_id', $tenantId)
            ->where('s.kind', InvoiceScopes::SCHOOL)
            ->whereIn('s.invoice_id', $ids)
            ->when($within !== null, fn (Builder $query) => $query->whereIn('s.organization_id', $within ?? []))
            ->groupBy('s.organization_id', 'o.code', 'o.name', 's.class_id')
            ->orderBy('o.code')
            ->get(['s.organization_id', 'o.code', 'o.name', 's.class_id', DB::raw('MAX(s.class_name) AS class_name')]);

        $schools = [];

        foreach ($schoolRows as $row) {
            $key = (string) $row->organization_id;
            $schools[$key] ??= ['value' => $key, 'label' => (string) $row->code.' — '.(string) $row->name, 'classes' => []];
            $schools[$key]['classes'][] = $row->class_id === null
                ? ['value' => self::NO_CLASS, 'label' => 'Tanpa kelas']
                : ['value' => (string) $row->class_id, 'label' => (string) $row->class_name];
        }

        foreach ($schools as $key => $school) {
            usort($school['classes'], fn (array $a, array $b): int => ($a['value'] === self::NO_CLASS) <=> ($b['value'] === self::NO_CLASS) ?: strnatcasecmp($a['label'], $b['label']));
            $schools[$key] = $school;
        }

        $dormitoryRows = DB::table('fn_invoice_scopes as s')
            ->where('s.tenant_id', $tenantId)
            ->where('s.kind', InvoiceScopes::DORMITORY)
            ->whereIn('s.invoice_id', $ids)
            ->when($within !== null, fn (Builder $query) => $query->whereIn('s.organization_id', $within ?? []))
            ->groupBy('s.dormitory_id', 's.building_id', 's.room_id')
            ->get([
                's.dormitory_id', 's.building_id', 's.room_id',
                DB::raw('MAX(s.dormitory_name) AS dormitory_name'), DB::raw('MAX(s.building_name) AS building_name'), DB::raw('MAX(s.room_name) AS room_name'),
            ]);

        $dormitories = [];

        foreach ($dormitoryRows as $row) {
            $dormitory = (string) $row->dormitory_id;
            $building = (string) $row->building_id;
            $dormitories[$dormitory] ??= ['value' => $dormitory, 'label' => (string) $row->dormitory_name, 'buildings' => []];
            $dormitories[$dormitory]['buildings'][$building] ??= ['value' => $building, 'label' => (string) $row->building_name, 'rooms' => []];
            $dormitories[$dormitory]['buildings'][$building]['rooms'][] = ['value' => (string) $row->room_id, 'label' => (string) $row->room_name];
        }

        $sortedDormitories = [];

        foreach ($dormitories as $dormitory) {
            $buildings = [];

            foreach ($dormitory['buildings'] as $building) {
                usort($building['rooms'], fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
                $buildings[] = $building;
            }

            usort($buildings, fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
            $sortedDormitories[] = ['value' => $dormitory['value'], 'label' => $dormitory['label'], 'buildings' => $buildings];
        }

        usort($sortedDormitories, fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

        return ['schools' => array_values($schools), 'dormitories' => $sortedDormitories];
    }
}
