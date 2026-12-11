import type { CSSProperties } from 'react';
import { CARD_HEIGHT, CARD_WIDTH, LAYOUT } from '@/lib/id-card-layout';
import type { Box } from '@/lib/id-card-layout';

export type PrintCard = {
    key: string;
    name: string;
    /** Alamat foto (null = belum berfoto). */
    photo: string | null;
    rows: { label: string; value: string }[];
    /** Alamat gambar QR. */
    qr: string;
    validUntil: string;
};

export type CardDesign = {
    /** Alamat gambar latar (null = desain bawaan / tanpa sisi belakang). */
    front: string | null;
    back: string | null;
    textColor: 'GELAP' | 'PUTIH';
    /** Untuk desain bawaan: nama lembaga & judul kartu. */
    organization: string;
    title: string;
};

const mm = (value: number) => `${value}mm`;

function boxStyle(box: Box): CSSProperties {
    return {
        position: 'absolute',
        left: mm(box.x),
        top: mm(box.y),
        width: mm(box.w),
        height: mm(box.h),
    };
}

/**
 * Satu sisi kartu identitas 85,6 × 54 mm (PRD-012 KT-2). Latar dari gambar desain unggahan (sebagai <img>, bukan
 * latar CSS, supaya ikut tercetak tanpa pengaturan "Background graphics"), isian diletakkan sesuai LAYOUT.
 */
export function CardFace({
    card,
    design,
    side,
}: {
    card: PrintCard | null;
    design: CardDesign;
    side: 'front' | 'back';
}) {
    const light = design.textColor === 'PUTIH';
    const image = side === 'front' ? design.front : design.back;

    return (
        <div
            className="relative overflow-hidden bg-white"
            style={{
                width: mm(CARD_WIDTH),
                height: mm(CARD_HEIGHT),
                color: light ? '#ffffff' : '#1f1d24',
                textShadow: light ? '0 0 0.4mm rgba(0,0,0,0.45)' : undefined,
            }}
        >
            {image && (
                <img
                    src={image}
                    alt=""
                    className="absolute inset-0 size-full"
                    style={{ objectFit: 'fill' }}
                />
            )}

            {side === 'front' && !design.front && (
                // Desain bawaan: pita biru merek dengan nama lembaga & judul kartu.
                <div
                    className="flex flex-col justify-center bg-[#4a5ae6] text-white"
                    style={{
                        ...boxStyle(LAYOUT.header),
                        paddingInline: mm(4),
                        textShadow: 'none',
                    }}
                >
                    <p
                        className="truncate font-bold"
                        style={{ fontSize: mm(3), lineHeight: 1.15 }}
                    >
                        {design.organization}
                    </p>
                    <p
                        className="font-semibold tracking-wide"
                        style={{ fontSize: mm(2.2), lineHeight: 1.2 }}
                    >
                        {design.title}
                    </p>
                </div>
            )}

            {side === 'front' && card && (
                <>
                    <div
                        className="overflow-hidden bg-neutral-100"
                        style={{
                            ...boxStyle(LAYOUT.photo),
                            border: '0.3mm solid #ffffff',
                            borderRadius: mm(1),
                        }}
                    >
                        {card.photo ? (
                            <img
                                src={card.photo}
                                alt=""
                                className="size-full object-cover"
                            />
                        ) : (
                            <span
                                className="flex size-full items-center justify-center text-center text-neutral-500"
                                style={{ fontSize: mm(2), textShadow: 'none' }}
                            >
                                Foto belum ada
                            </span>
                        )}
                    </div>

                    <p
                        className="line-clamp-2 font-bold"
                        style={{
                            ...boxStyle(LAYOUT.name),
                            fontSize: mm(3.4),
                            lineHeight: 1.18,
                            height: 'auto',
                            maxHeight: mm(LAYOUT.name.h),
                        }}
                    >
                        {card.name}
                    </p>

                    <dl
                        style={{
                            ...boxStyle(LAYOUT.rows),
                            fontSize: mm(2.5),
                            lineHeight: 1.25,
                        }}
                    >
                        {card.rows.slice(0, 3).map((row) => (
                            <div
                                key={row.label}
                                className="flex gap-[1.2mm]"
                                style={{ marginBottom: mm(0.9) }}
                            >
                                <dt
                                    className="shrink-0 whitespace-nowrap opacity-80"
                                    style={{ width: mm(12.5) }}
                                >
                                    {row.label}
                                </dt>
                                <dd className="min-w-0 truncate font-semibold">
                                    {row.value}
                                </dd>
                            </div>
                        ))}
                    </dl>

                    <div
                        className="bg-white"
                        style={{
                            ...boxStyle(LAYOUT.qr),
                            padding: mm(0.7),
                            borderRadius: mm(0.8),
                        }}
                    >
                        <img src={card.qr} alt="" className="size-full" />
                    </div>

                    <p
                        style={{
                            ...boxStyle(LAYOUT.validity),
                            fontSize: mm(2.2),
                        }}
                    >
                        Berlaku s.d. {card.validUntil}
                    </p>
                </>
            )}
        </div>
    );
}
