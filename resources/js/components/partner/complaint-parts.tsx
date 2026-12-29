import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { formatDate } from '@/components/partner/settlement-parts';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';

export type ComplaintStatus =
    | 'BARU'
    | 'DITERUSKAN'
    | 'DITANGGAPI'
    | 'SELESAI'
    | 'DITOLAK';

const variants = {
    BARU: 'default',
    DITERUSKAN: 'secondary',
    DITANGGAPI: 'default',
    SELESAI: 'outline',
    DITOLAK: 'destructive',
} as const;

export function ComplaintBadge({
    status,
    label,
}: {
    status: ComplaintStatus;
    label: string;
}) {
    return <Badge variant={variants[status]}>{label}</Badge>;
}

/** Kutipan uraian atau tanggapan; baris baru dipertahankan. */
export function Quote({
    title,
    date,
    children,
}: {
    title?: string;
    date?: string | null;
    children: string;
}) {
    return (
        <div className={title ? 'rounded-md bg-muted p-3' : ''}>
            {title && (
                <p className="mb-1 text-xs text-muted-foreground">
                    {title}
                    {date && `, ${formatDate(date)}`}
                </p>
            )}
            <p className="text-sm break-words whitespace-pre-line">
                {children}
            </p>
        </div>
    );
}

export function TextAreaField({
    id,
    name,
    label,
    hint,
    max,
    error,
}: {
    id: string;
    name: string;
    label: string;
    hint?: ReactNode;
    max: number;
    error?: string;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <textarea
                id={id}
                name={name}
                rows={5}
                minLength={10}
                maxLength={max}
                required
                className="w-full rounded-md border border-input bg-transparent px-3.5 py-2.5 text-base transition-colors outline-none placeholder:text-muted-foreground hover:border-foreground/60 focus-visible:border-primary focus-visible:ring-1 focus-visible:ring-primary md:text-sm"
            />
            <p className="text-xs text-muted-foreground">
                {hint ?? `10–${max} karakter.`}
            </p>
            <InputError message={error} />
        </div>
    );
}
