import { Form, Head, Link } from '@inertiajs/react';
import { ConfirmAction } from '@/components/confirm-action';
import { PushDevices } from '@/components/core/push-devices';
import type { PushSettings } from '@/components/core/push-devices';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';

type Kind = {
    key: string;
    label: string;
    description: string;
    group: string;
    enabled: boolean;
    whatsapp: boolean;
    push: boolean;
};

type WhatsApp = { phone: string | null; since: string | null };

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

/**
 * Pengaturan → Notifikasi (PRD-010 DM-15, DM-16): sakelar per jenis untuk email, WhatsApp, dan push
 * (PRD-016 NT-1) + persetujuan WhatsApp.
 */
export default function Notifications({
    kinds,
    email,
    whatsapp,
    push,
    errors,
}: {
    kinds: Kind[];
    email: string | null;
    whatsapp: WhatsApp;
    push: PushSettings;
    errors?: { whatsapp?: string; push?: string };
}) {
    const groups = [...new Set(kinds.map((kind) => kind.group))];
    const waOn = whatsapp.since !== null;

    return (
        <>
            <Head title="Notifikasi" />

            <h1 className="sr-only">Notifikasi</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Notifikasi"
                    description="Pilih pemberitahuan yang ingin Anda terima lewat HP, email, dan WhatsApp."
                />

                <PushDevices settings={push} error={errors?.push} />

                <div className="grid gap-3 text-sm sm:grid-cols-2">
                    <div className="rounded-lg border p-3">
                        <p className="font-medium">Email</p>
                        {email === null ? (
                            <p className="text-amber-700 dark:text-amber-400">
                                Belum ada alamat email.{' '}
                                <Link
                                    href="/settings/profile"
                                    className="underline"
                                >
                                    Isi di Profil
                                </Link>
                                .
                            </p>
                        ) : (
                            <p className="break-all text-muted-foreground">
                                {email}
                            </p>
                        )}
                    </div>
                    <div className="space-y-2 rounded-lg border p-3">
                        <p className="font-medium">WhatsApp</p>
                        {whatsapp.phone === null ? (
                            <p className="text-amber-700 dark:text-amber-400">
                                Nomor HP belum tercatat. Minta petugas
                                melengkapinya.
                            </p>
                        ) : (
                            <p className="text-muted-foreground">
                                {whatsapp.phone} ·{' '}
                                {waOn
                                    ? `aktif sejak ${dateFormat.format(new Date(whatsapp.since ?? ''))}`
                                    : 'belum aktif'}
                            </p>
                        )}
                        {whatsapp.phone !== null && (
                            <ConfirmAction
                                trigger={
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        type="button"
                                    >
                                        {waOn
                                            ? 'Matikan WhatsApp'
                                            : 'Terima lewat WhatsApp'}
                                    </Button>
                                }
                                title={
                                    waOn
                                        ? 'Matikan notifikasi WhatsApp?'
                                        : 'Terima notifikasi lewat WhatsApp?'
                                }
                                description={
                                    waOn
                                        ? 'Anda tidak akan menerima pesan WhatsApp dari aplikasi ini lagi.'
                                        : `Pesan pemberitahuan akan dikirim ke ${whatsapp.phone}. Anda bisa mematikannya kapan saja di sini atau dengan membalas BERHENTI.`
                                }
                                action="/settings/notifikasi/whatsapp"
                                confirmLabel={waOn ? 'Matikan' : 'Nyalakan'}
                                destructive={waOn}
                                hidden={{ aktif: waOn ? '0' : '1' }}
                            />
                        )}
                        <InputError message={errors?.whatsapp} />
                    </div>
                </div>

                {kinds.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Belum ada notifikasi untuk peran Anda.
                    </p>
                ) : (
                    <Form
                        action="/settings/notifikasi"
                        method="post"
                        options={{ preserveScroll: true }}
                        className="space-y-6"
                    >
                        {({ processing }) => (
                            <>
                                {groups.map((group) => (
                                    <fieldset key={group} className="space-y-2">
                                        <legend className="mb-2 text-sm font-medium">
                                            {group}
                                        </legend>
                                        {kinds
                                            .filter(
                                                (kind) => kind.group === group,
                                            )
                                            .map((kind) => (
                                                <div
                                                    key={kind.key}
                                                    className="space-y-2 rounded-lg border p-3 text-sm"
                                                >
                                                    <div>
                                                        <p className="font-medium">
                                                            {kind.label}
                                                        </p>
                                                        <p className="text-muted-foreground">
                                                            {kind.description}
                                                        </p>
                                                    </div>
                                                    <div className="flex flex-wrap gap-x-5 gap-y-2">
                                                        <label className="flex min-h-8 cursor-pointer items-center gap-2">
                                                            <input
                                                                type="checkbox"
                                                                name="push[]"
                                                                value={kind.key}
                                                                defaultChecked={
                                                                    kind.push
                                                                }
                                                                className="size-4 accent-primary"
                                                                aria-label={`HP: ${kind.label}`}
                                                            />
                                                            HP
                                                        </label>
                                                        <label className="flex min-h-8 cursor-pointer items-center gap-2">
                                                            <input
                                                                type="checkbox"
                                                                name="enabled[]"
                                                                value={kind.key}
                                                                defaultChecked={
                                                                    kind.enabled
                                                                }
                                                                className="size-4 accent-primary"
                                                                aria-label={`Email: ${kind.label}`}
                                                            />
                                                            Email
                                                        </label>
                                                        <label className="flex min-h-8 cursor-pointer items-center gap-2">
                                                            <input
                                                                type="checkbox"
                                                                name="whatsapp[]"
                                                                value={kind.key}
                                                                defaultChecked={
                                                                    kind.whatsapp
                                                                }
                                                                className="size-4 accent-primary"
                                                                aria-label={`WhatsApp: ${kind.label}`}
                                                            />
                                                            WhatsApp
                                                        </label>
                                                    </div>
                                                </div>
                                            ))}
                                    </fieldset>
                                ))}
                                {!waOn && (
                                    <p className="text-xs text-muted-foreground">
                                        Pilihan WhatsApp berlaku setelah
                                        notifikasi WhatsApp dinyalakan.
                                    </p>
                                )}
                                <Button type="submit" disabled={processing}>
                                    Simpan
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [{ title: 'Notifikasi', href: '/settings/notifikasi' }],
};
