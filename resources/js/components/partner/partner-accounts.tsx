import { Form } from '@inertiajs/react';
import { Link2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import {
    IssuedPasswordDialog,
    useIssuedPassword,
} from '@/components/core/issued-password';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { MemberAccountForm } from '@/components/partner/member-account-form';
import { PartnerMembers } from '@/components/partner/partner-members';
import type { PartnerMemberRow } from '@/components/partner/partner-members';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Bagian Akun mitra di detail mitra; hanya dikirim server ke Admin Yayasan (PRD-015 §6.2). */
export function PartnerAccounts({
    partner,
    members,
    roles,
}: {
    partner: { id: string; contact_name: string; is_active: boolean };
    members: PartnerMemberRow[];
    roles: { value: string; label: string }[];
}) {
    const [open, setOpen] = useState<'create' | 'link' | null>(null);
    const issued = useIssuedPassword();
    const url = `/mitra/${partner.id}/akun`;
    const close = () => setOpen(null);

    return (
        <section aria-labelledby="accounts-title" className="rounded-xl border">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                <div className="min-w-0">
                    <h2 id="accounts-title" className="font-medium">
                        Akun mitra
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Penanggung jawab membuat sendiri akun pegawainya dari
                        menu Usaha saya.
                    </p>
                </div>
                {partner.is_active && (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen('link')}
                        >
                            <Link2 />
                            Tautkan akun yang ada
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen('create')}
                        >
                            <UserPlus />
                            Buat akun penanggung jawab
                        </Button>
                    </div>
                )}
            </div>
            <PartnerMembers
                members={members}
                baseUrl={url}
                showRole
                emptyText="Belum ada akun. Buat akun penanggung jawab agar mitra bisa login."
            />

            <FormDialog
                open={open === 'create'}
                onOpenChange={(value) => !value && close()}
                title="Buat akun penanggung jawab"
                description="Kata sandi sementara tampil satu kali setelah akun dibuat."
            >
                <MemberAccountForm
                    action={url}
                    defaultName={partner.contact_name}
                    onDone={close}
                />
            </FormDialog>

            <FormDialog
                open={open === 'link'}
                onOpenChange={(value) => !value && close()}
                title="Tautkan akun yang ada"
                description="Untuk orang yang sudah punya akun Educore, mis. orang tua santri. Menu lamanya tidak berubah."
            >
                <Form
                    action={`${url}/tautkan`}
                    method="post"
                    errorBag="member-link"
                    options={{ preserveScroll: true }}
                    onSuccess={close}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="link-login">
                                    Username atau email
                                </Label>
                                <Input
                                    id="link-login"
                                    name="login"
                                    maxLength={255}
                                    autoComplete="off"
                                    autoCapitalize="none"
                                    required
                                />
                                <InputError message={errors.login} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="link-role">
                                    Peran di mitra
                                </Label>
                                <select
                                    id="link-role"
                                    name="role"
                                    className={selectClass}
                                >
                                    {roles.map((role) => (
                                        <option
                                            key={role.value}
                                            value={role.value}
                                        >
                                            {role.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.role} />
                            </div>
                            <InputError message={errors.form} />
                            <Button type="submit" disabled={processing}>
                                Tautkan
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>

            <IssuedPasswordDialog
                issued={issued.value}
                onClose={issued.clear}
            />
        </section>
    );
}
