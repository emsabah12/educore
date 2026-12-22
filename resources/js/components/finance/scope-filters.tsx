import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/native-select';

type Option = { value: string; label: string };

/** Lingkup tagihan saat terbit (FN-10b, PRD-003 §25.4): sekolah + kelas, asrama + gedung + kamar. */
export type ScopeValue = {
    school: string | null;
    class: string | null;
    dormitory: string | null;
    building: string | null;
    room: string | null;
};

export type ScopeOptions = {
    schools: (Option & { classes: Option[] })[];
    dormitories: (Option & {
        buildings: (Option & { rooms: Option[] })[];
    })[];
};

/** Nama isian di URL (sama di Tagihan & Tunggakan). */
export const scopeParams = (
    scope: ScopeValue,
): Record<string, string | null> => ({
    sekolah: scope.school,
    kelas_sekolah: scope.class,
    asrama: scope.dormitory,
    gedung: scope.building,
    kamar: scope.room,
});

/** Semua isian lingkup dikosongkan (mis. saat ganti lembaga atau tahun ajaran). */
export const clearScope: Record<string, null> = {
    sekolah: null,
    kelas_sekolah: null,
    asrama: null,
    gedung: null,
    kamar: null,
};

/**
 * Saringan Sekolah → Kelas dan Asrama → Gedung → Kamar. Pilihan diambil dari lingkup tagihan yang sedang dilihat;
 * tingkat bawah baru muncul setelah induknya dipilih. Tidak tampil bila tagihan belum punya lingkup.
 */
export function ScopeFilters({
    idPrefix,
    scope,
    options,
    onChange,
}: {
    idPrefix: string;
    scope: ScopeValue;
    options: ScopeOptions;
    onChange: (overrides: Record<string, string | null>) => void;
}) {
    if (options.schools.length === 0 && options.dormitories.length === 0) {
        return null;
    }

    const school = options.schools.find((item) => item.value === scope.school);
    const dormitory = options.dormitories.find(
        (item) => item.value === scope.dormitory,
    );
    const building = dormitory?.buildings.find(
        (item) => item.value === scope.building,
    );

    return (
        <>
            {options.schools.length > 0 && (
                <ScopeSelect
                    id={`${idPrefix}-school`}
                    label="Sekolah"
                    value={scope.school}
                    empty="Semua sekolah"
                    options={options.schools}
                    onChange={(value) =>
                        onChange({ sekolah: value, kelas_sekolah: null })
                    }
                />
            )}
            {school !== undefined && school.classes.length > 0 && (
                <ScopeSelect
                    id={`${idPrefix}-school-class`}
                    label="Kelas di sekolah"
                    value={scope.class}
                    empty="Semua kelas"
                    options={school.classes}
                    onChange={(value) => onChange({ kelas_sekolah: value })}
                />
            )}
            {options.dormitories.length > 0 && (
                <ScopeSelect
                    id={`${idPrefix}-dormitory`}
                    label="Asrama"
                    value={scope.dormitory}
                    empty="Semua asrama"
                    options={options.dormitories}
                    onChange={(value) =>
                        onChange({ asrama: value, gedung: null, kamar: null })
                    }
                />
            )}
            {dormitory !== undefined && (
                <ScopeSelect
                    id={`${idPrefix}-building`}
                    label="Gedung"
                    value={scope.building}
                    empty="Semua gedung"
                    options={dormitory.buildings}
                    onChange={(value) =>
                        onChange({ gedung: value, kamar: null })
                    }
                />
            )}
            {building !== undefined && (
                <ScopeSelect
                    id={`${idPrefix}-room`}
                    label="Kamar"
                    value={scope.room}
                    empty="Semua kamar"
                    options={building.rooms}
                    onChange={(value) => onChange({ kamar: value })}
                />
            )}
        </>
    );
}

function ScopeSelect({
    id,
    label,
    value,
    empty,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: string | null;
    empty: string;
    options: Option[];
    onChange: (value: string | null) => void;
}) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value || null)}
            >
                <option value="">{empty}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}
