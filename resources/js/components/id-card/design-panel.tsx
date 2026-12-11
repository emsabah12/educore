import { Form } from '@inertiajs/react';
import { Download, ImageUp } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    CARD_HEIGHT,
    CARD_WIDTH,
    DESIGN_HEIGHT_PX,
    DESIGN_WIDTH_PX,
    guideImage,
} from '@/lib/id-card-layout';

export type DesignInfo = {
    frontUrl: string | null;
    backUrl: string | null;
    textColor: 'GELAP' | 'PUTIH';
};

async function downloadGuide() {
    const blob = await guideImage();

    if (!blob) {
        return;
    }

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'panduan-letak-kartu-educore.png';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/**
 * Desain kartu per lembaga & jenis (PRD-012 KT-2 §4.2): unggah latar depan/belakang sendiri; sistem memberi format
 * letak (unduh panduan PNG) dan menaruh isian di atasnya.
 */
export function DesignPanel({
    design,
    saveUrl,
    organizationId,
}: {
    design: DesignInfo;
    saveUrl: string;
    organizationId: string;
}) {
    const [textColor, setTextColor] = useState(design.textColor);

    return (
        <section className="space-y-4 rounded-xl border p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="space-y-1">
                    <h2 className="font-semibold">Desain kartu lembaga ini</h2>
                    <p className="text-sm text-muted-foreground">
                        Buat latar kartu di CorelDRAW/Canva berukuran{' '}
                        {CARD_WIDTH} × {CARD_HEIGHT} mm lanskap (
                        {DESIGN_WIDTH_PX} × {DESIGN_HEIGHT_PX} piksel), PNG/JPG
                        maks. 2 MB. Pakai panduan letak sebagai lapisan acuan:
                        foto, nama, nomor, dan QR diisi sistem di kotak-kotak
                        itu.
                    </p>
                </div>
                <Button type="button" variant="outline" onClick={downloadGuide}>
                    <Download />
                    Unduh panduan letak
                </Button>
            </div>

            <Form
                action={saveUrl}
                method="post"
                options={{ preserveScroll: true }}
                resetOnSuccess
                className="space-y-4"
            >
                {({ errors, processing }) => (
                    <>
                        <input
                            type="hidden"
                            name="organization_id"
                            value={organizationId}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            {(
                                [
                                    ['front', 'Latar depan', design.frontUrl],
                                    [
                                        'back',
                                        'Latar belakang (opsional)',
                                        design.backUrl,
                                    ],
                                ] as const
                            ).map(([field, label, url]) => (
                                <div key={field} className="space-y-2">
                                    <Label htmlFor={`design-${field}`}>
                                        {label}
                                    </Label>
                                    <div
                                        className="flex items-center justify-center overflow-hidden rounded-md border bg-muted text-xs text-muted-foreground"
                                        style={{ aspectRatio: '85.6 / 54' }}
                                    >
                                        {url ? (
                                            <img
                                                src={url}
                                                alt={label}
                                                className="size-full object-fill"
                                            />
                                        ) : field === 'front' ? (
                                            'Belum ada — dipakai desain bawaan'
                                        ) : (
                                            'Tanpa sisi belakang'
                                        )}
                                    </div>
                                    <Input
                                        id={`design-${field}`}
                                        name={field}
                                        type="file"
                                        accept="image/png,image/jpeg"
                                    />
                                    {url && (
                                        <div className="flex items-center gap-2">
                                            <Checkbox
                                                id={`design-remove-${field}`}
                                                name={`remove_${field}`}
                                                value="1"
                                            />
                                            <Label
                                                htmlFor={`design-remove-${field}`}
                                                className="font-normal"
                                            >
                                                Hapus gambar ini
                                            </Label>
                                        </div>
                                    )}
                                    <InputError message={errors[field]} />
                                </div>
                            ))}
                        </div>

                        <div className="grid max-w-xs gap-1.5">
                            <Label htmlFor="design-text-color">
                                Warna teks isian
                            </Label>
                            <select
                                id="design-text-color"
                                name="text_color"
                                className={selectClass}
                                value={textColor}
                                onChange={(event) =>
                                    setTextColor(
                                        event.target.value as 'GELAP' | 'PUTIH',
                                    )
                                }
                            >
                                <option value="GELAP">
                                    Gelap (untuk latar terang)
                                </option>
                                <option value="PUTIH">
                                    Putih (untuk latar gelap)
                                </option>
                            </select>
                            <InputError message={errors.text_color} />
                        </div>

                        <Button type="submit" disabled={processing}>
                            <ImageUp />
                            Simpan desain
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}
