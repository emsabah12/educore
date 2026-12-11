import { router } from '@inertiajs/react';
import { Camera, LoaderCircle, Trash2, UserRound } from 'lucide-react';
import { useRef, useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { PhotoError, preparePhoto } from '@/lib/photo';
import { cn } from '@/lib/utils';

export type PersonPhotoProps = {
    /** Alamat foto (null = belum ada atau tidak boleh dilihat). */
    url: string | null;
    canEdit: boolean;
    uploadUrl: string;
};

/**
 * Kotak foto 3:4 di detail siswa/pegawai (PRD-012 KT-1): tampilkan foto atau inisial; bagi yang berhak,
 * tombol Unggah/Ganti (diolah dulu di peramban) dan Hapus (konfirmasi).
 */
export function PersonPhoto({
    photo,
    name,
    className,
}: {
    photo: PersonPhotoProps;
    name: string;
    className?: string;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const initials = name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join('');

    async function onFile(file: File | undefined) {
        if (!file) {
            return;
        }

        setError(null);
        setBusy(true);

        try {
            const blob = await preparePhoto(file);
            router.post(
                photo.uploadUrl,
                { photo: new File([blob], 'foto.jpg', { type: 'image/jpeg' }) },
                {
                    forceFormData: true,
                    preserveScroll: true,
                    onError: (errors) =>
                        setError(errors.photo ?? 'Foto gagal disimpan.'),
                    onFinish: () => setBusy(false),
                },
            );
        } catch (exception) {
            setError(
                exception instanceof PhotoError
                    ? exception.message
                    : 'Foto gagal diolah. Coba foto lain.',
            );
            setBusy(false);
        } finally {
            if (input.current) {
                input.current.value = '';
            }
        }
    }

    return (
        <div className={cn('flex flex-col items-start gap-2', className)}>
            <div className="relative flex aspect-[3/4] w-24 items-center justify-center overflow-hidden rounded-lg border bg-muted text-muted-foreground sm:w-28">
                {photo.url ? (
                    <img
                        src={photo.url}
                        alt={`Foto ${name}`}
                        className="size-full object-cover"
                    />
                ) : initials ? (
                    <span className="text-2xl font-semibold">{initials}</span>
                ) : (
                    <UserRound className="size-8" />
                )}
                {busy && (
                    <div className="absolute inset-0 flex items-center justify-center bg-background/70">
                        <LoaderCircle className="size-6 animate-spin" />
                    </div>
                )}
            </div>

            {photo.canEdit && (
                <div className="flex flex-wrap gap-1">
                    <input
                        ref={input}
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={(event) => onFile(event.target.files?.[0])}
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={busy}
                        onClick={() => input.current?.click()}
                    >
                        <Camera />
                        {photo.url ? 'Ganti' : 'Unggah foto'}
                    </Button>
                    {photo.url && (
                        <ConfirmAction
                            trigger={
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    disabled={busy}
                                    aria-label="Hapus foto"
                                >
                                    <Trash2 />
                                </Button>
                            }
                            title="Hapus foto?"
                            description={`Foto ${name} dihapus dari Educore. Kartu yang sudah dicetak tidak berubah.`}
                            action={photo.uploadUrl}
                            method="delete"
                            confirmLabel="Hapus foto"
                        />
                    )}
                </div>
            )}
            <InputError message={error ?? undefined} />
        </div>
    );
}
