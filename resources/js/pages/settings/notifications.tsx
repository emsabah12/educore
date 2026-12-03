import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';

type Kind = {
    key: string;
    label: string;
    description: string;
    group: string;
    enabled: boolean;
};

/**
 * Pengaturan → Notifikasi email (PRD-010 DM-15): sakelar per jenis email yang relevan bagi akun ini.
 */
export default function Notifications({
    kinds,
    email,
}: {
    kinds: Kind[];
    email: string | null;
}) {
    const groups = [...new Set(kinds.map((kind) => kind.group))];

    return (
        <>
            <Head title="Notifikasi email" />

            <h1 className="sr-only">Notifikasi email</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Notifikasi email"
                    description="Pilih email pemberitahuan yang ingin Anda terima."
                />

                {email === null ? (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                        Akun Anda belum punya alamat email, jadi belum ada email
                        yang dikirim.{' '}
                        <Link href="/settings/profile" className="underline">
                            Isi email di Profil
                        </Link>
                        .
                    </p>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Dikirim ke <span className="font-medium">{email}</span>.
                    </p>
                )}

                {kinds.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Belum ada notifikasi email untuk peran Anda.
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
                                                <label
                                                    key={kind.key}
                                                    className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        name="enabled[]"
                                                        value={kind.key}
                                                        defaultChecked={
                                                            kind.enabled
                                                        }
                                                        className="mt-0.5 size-4 accent-primary"
                                                    />
                                                    <span>
                                                        <span className="block font-medium">
                                                            {kind.label}
                                                        </span>
                                                        <span className="block text-muted-foreground">
                                                            {kind.description}
                                                        </span>
                                                    </span>
                                                </label>
                                            ))}
                                    </fieldset>
                                ))}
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
    breadcrumbs: [{ title: 'Notifikasi email', href: '/settings/notifikasi' }],
};
