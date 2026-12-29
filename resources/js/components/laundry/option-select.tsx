import { selectClass } from '@/components/native-select';
import { Label } from '@/components/ui/label';

export type Option = { value: string; label: string };

export function OptionSelect({
    id,
    label,
    value,
    options,
    all,
    onChange,
}: {
    id: string;
    label: string;
    value: string | null;
    options: Option[];
    /** Teks pilihan "semua"; tanpa ini wajib memilih. */
    all?: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value)}
            >
                {all && <option value="">{all}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}
