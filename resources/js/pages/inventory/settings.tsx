import { Form, Head } from '@inertiajs/react';
import type { RulesData, TargetOptions } from '@/components/core/scoped-rules';
import {
    EnforcedCheckbox,
    RuleDialog,
    RulesPanel,
    TargetFields,
} from '@/components/core/scoped-rules';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { formatRupiah } from '@/components/inventory/format';
import type { FundSourceRow } from '@/components/inventory/fund-sources-panel';
import { FundSourcesPanel } from '@/components/inventory/fund-sources-panel';
import type { PrintProfileData } from '@/components/inventory/print-profile-panel';
import { PrintProfilePanel } from '@/components/inventory/print-profile-panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    writeoffLimit: RulesData;
    targets: TargetOptions;
    defaultLimit: number;
    fundSources: FundSourceRow[];
    printProfile: PrintProfileData | null;
};

/**
 * Pengaturan → Sarpras (PRD-013 §11.2 butir 7, IV-7b): batas persetujuan penghapusan berjenjang (pola KS-5), sumber
 * dana aset (§21.2), dan identitas cetak KIR format pemerintah (§21.3).
 */
export default function InventorySettings({
    writeoffLimit,
    targets,
    defaultLimit,
    fundSources,
    printProfile,
}: Props) {
    return (
        <>
            <Head title="Pengaturan Sarpras" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Pengaturan Sarpras"
                    description="Aturan yang berlaku untuk inventaris seluruh yayasan."
                />

                <section
                    aria-label="Batas persetujuan penghapusan"
                    className="space-y-3"
                >
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <Heading
                            variant="small"
                            title="Batas persetujuan penghapusan aset"
                            description={`Pengajuan penghapusan yang total nilai perolehannya di atas batas ini perlu persetujuan kedua dari Yayasan sesudah disetujui pimpinan lembaga. Bawaan ${formatRupiah(defaultLimit)}; isi 0 untuk tanpa batas.`}
                        />
                        <RuleDialog label="Atur batas penghapusan">
                            {(close) => (
                                <Form
                                    action="/sarpras/pengaturan/batas-penghapusan"
                                    method="post"
                                    errorBag="writeoffLimit"
                                    options={{ preserveScroll: true }}
                                    onSuccess={close}
                                    className="space-y-3"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <TargetFields
                                                idPrefix="writeoff-limit"
                                                options={targets}
                                                errors={errors}
                                            />
                                            <div className="grid gap-1.5 sm:max-w-64">
                                                <Label htmlFor="writeoff-limit-value">
                                                    Batas (Rp)
                                                </Label>
                                                <Input
                                                    id="writeoff-limit-value"
                                                    name="limit"
                                                    inputMode="numeric"
                                                    placeholder="mis. 5.000.000"
                                                    required
                                                />
                                                <InputError
                                                    message={errors.limit}
                                                />
                                            </div>
                                            <InputError message={errors.form} />
                                            <EnforcedCheckbox text="Kunci: lembaga di bawahnya tidak bisa memakai batas lain." />
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                Simpan batas
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                        </RuleDialog>
                    </div>
                    <RulesPanel
                        data={writeoffLimit}
                        emptyText={`Belum ada pengaturan. Semua lembaga: bawaan ${formatRupiah(defaultLimit)}.`}
                        usageTitle="Batas yang berlaku di tiap lembaga"
                    />
                </section>

                <FundSourcesPanel sources={fundSources} />

                {printProfile && (
                    <PrintProfilePanel
                        data={printProfile}
                        organizations={targets.organizations}
                    />
                )}
            </div>
        </>
    );
}
