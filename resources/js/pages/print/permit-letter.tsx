import { Head } from '@inertiajs/react';
import {
    PaperToolbar,
    ThermalQr,
    ThermalRow,
    ThermalRule,
    ThermalSheet,
    usePaperFormat,
} from '@/components/finance/paper-format';
import { VerifyQr } from '@/components/finance/verify-qr';

type Letter = {
    id: string;
    tenant: string;
    organization: string;
    dormitory: string;
    room: string;
    name: string;
    kind: 'KELUAR' | 'PULANG';
    kind_label: string;
    purpose: string;
    destination: string | null;
    planned_out_at: string;
    planned_return_at: string;
    pickup_name: string | null;
    pickup_relation: string | null;
    status: 'DISETUJUI' | 'KELUAR' | 'KEMBALI';
    status_label: string;
    requested_by_name: string | null;
    decided_by_name: string | null;
    decided_at: string | null;
    decision_note: string | null;
    out_at: string | null;
    returned_at: string | null;
    verify_url: string;
    verify_qr: string;
};

type Props = {
    letter: Letter;
    backUrl: string;
    backLabel: string;
};

const longStamp = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});
const shortStamp = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

const long = (value: string) => longStamp.format(new Date(value));
const short = (value: string) => shortStamp.format(new Date(value));

/**
 * Surat izin keluar/pulang santri (PRD-010 §5.5, DM-9b): A5 atau struk 58/80 mm, dengan QR cek keaslian untuk
 * petugas gerbang. Hanya izin yang sudah disetujui; izin yang sudah selesai diberi tanda SELESAI.
 */
export default function PrintPermitLetter({
    letter,
    backUrl,
    backLabel,
}: Props) {
    const [format, setFormat] = usePaperFormat();
    const done = letter.status === 'KEMBALI';
    const title = `SURAT ${letter.kind_label.toUpperCase()} SANTRI`;
    const pickup = [letter.pickup_name, letter.pickup_relation]
        .filter(Boolean)
        .join(' · ');

    return (
        <>
            <Head title={`Surat izin ${letter.name}`} />

            <div className="mx-auto max-w-2xl space-y-4 p-4 print:p-0">
                <PaperToolbar
                    backUrl={backUrl}
                    backLabel={backLabel}
                    format={format}
                    onFormatChange={setFormat}
                    sheetLabel="A5"
                />

                {format === 'A4' ? (
                    <>
                        <style>{'@page { size: A5; margin: 10mm; }'}</style>
                        <article className="relative mx-auto max-w-[148mm] space-y-4 rounded-lg border bg-white p-6 text-sm text-black print:max-w-none print:rounded-none print:border-0 print:p-0">
                            {done && (
                                <div
                                    aria-hidden
                                    className="pointer-events-none absolute inset-0 flex items-center justify-center"
                                >
                                    <span className="-rotate-12 rounded border-4 border-neutral-500 px-6 py-2 text-4xl font-bold tracking-widest text-neutral-500/70">
                                        SELESAI
                                    </span>
                                </div>
                            )}

                            <header className="border-b pb-3 text-center">
                                <p className="text-base font-semibold">
                                    {letter.tenant}
                                </p>
                                <p>
                                    {letter.organization} · {letter.dormitory}
                                </p>
                                <p className="mt-2 text-base font-bold tracking-wide">
                                    {title}
                                </p>
                            </header>

                            <dl className="grid grid-cols-[8rem_1fr] gap-x-2 gap-y-1">
                                <dt>Nama santri</dt>
                                <dd className="font-medium">: {letter.name}</dd>
                                <dt>Kamar</dt>
                                <dd>: {letter.room}</dd>
                                <dt>Keperluan</dt>
                                <dd>: {letter.purpose}</dd>
                                {letter.destination && (
                                    <>
                                        <dt>Tujuan</dt>
                                        <dd>: {letter.destination}</dd>
                                    </>
                                )}
                                <dt>Keluar</dt>
                                <dd>: {long(letter.planned_out_at)}</dd>
                                <dt>Wajib kembali</dt>
                                <dd className="font-semibold">
                                    : {long(letter.planned_return_at)}
                                </dd>
                                {pickup !== '' && (
                                    <>
                                        <dt>Penjemput</dt>
                                        <dd>: {pickup}</dd>
                                    </>
                                )}
                                {letter.decision_note && (
                                    <>
                                        <dt>Catatan</dt>
                                        <dd>: {letter.decision_note}</dd>
                                    </>
                                )}
                                {letter.out_at && (
                                    <>
                                        <dt>Berangkat</dt>
                                        <dd>: {short(letter.out_at)}</dd>
                                    </>
                                )}
                                {letter.returned_at && (
                                    <>
                                        <dt>Kembali</dt>
                                        <dd>: {short(letter.returned_at)}</dd>
                                    </>
                                )}
                            </dl>

                            <p className="text-xs">
                                Surat ini wajib dibawa selama izin dan
                                ditunjukkan kepada petugas saat keluar dan
                                kembali ke asrama.
                            </p>

                            <div className="flex flex-wrap items-end justify-between gap-4 pt-4">
                                <VerifyQr
                                    url={letter.verify_url}
                                    qr={letter.verify_qr}
                                />
                                <div className="w-48 text-center">
                                    <p>
                                        Disetujui
                                        {letter.decided_at &&
                                            `, ${short(letter.decided_at)}`}
                                    </p>
                                    <div className="h-14" />
                                    <p className="border-t pt-1">
                                        {letter.decided_by_name ??
                                            '..................'}
                                    </p>
                                </div>
                            </div>
                        </article>
                    </>
                ) : (
                    <ThermalSheet format={format}>
                        <div className="text-center">
                            <p className="font-sans font-bold">
                                {letter.tenant}
                            </p>
                            <p>{letter.dormitory}</p>
                            <p className="mt-1 font-bold tracking-wider">
                                {title}
                            </p>
                        </div>
                        {done && (
                            <p className="border-2 border-black py-0.5 text-center font-bold tracking-widest">
                                *** SELESAI ***
                            </p>
                        )}
                        <ThermalRule />
                        <p className="font-bold">{letter.name}</p>
                        <ThermalRow label="Kamar" value={letter.room} />
                        <p>Keperluan: {letter.purpose}</p>
                        {letter.destination && (
                            <p>Tujuan: {letter.destination}</p>
                        )}
                        <ThermalRule />
                        <p>Keluar: {short(letter.planned_out_at)}</p>
                        <p className="font-bold">
                            Wajib kembali: {short(letter.planned_return_at)}
                        </p>
                        {pickup !== '' && <p>Penjemput: {pickup}</p>}
                        {letter.decision_note && (
                            <p>Catatan: {letter.decision_note}</p>
                        )}
                        <p>Disetujui: {letter.decided_by_name ?? '-'}</p>
                        <ThermalRule />
                        <ThermalQr
                            url={letter.verify_url}
                            qr={letter.verify_qr}
                        />
                        <p className="text-center">
                            Tunjukkan kepada petugas gerbang
                        </p>
                    </ThermalSheet>
                )}
            </div>
        </>
    );
}
