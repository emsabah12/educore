import { Form } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Form akun baru orang mitra: nama & username; kata sandi sementara dibuat sistem (PRD-015 §6.2). */
export function MemberAccountForm({
    action,
    defaultName,
    onDone,
}: {
    action: string;
    defaultName?: string;
    onDone: () => void;
}) {
    return (
        <Form
            action={action}
            method="post"
            errorBag="member-create"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-1.5">
                        <Label htmlFor="member-name">Nama lengkap</Label>
                        <Input
                            id="member-name"
                            name="name"
                            defaultValue={defaultName}
                            maxLength={100}
                            required
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="member-username">Username</Label>
                        <Input
                            id="member-username"
                            name="username"
                            maxLength={50}
                            autoComplete="off"
                            autoCapitalize="none"
                            required
                        />
                        <p className="text-xs text-muted-foreground">
                            Huruf kecil, angka, titik, garis bawah, atau tanda
                            &quot;-&quot;, 3–50 karakter. Dipakai untuk login.
                        </p>
                        <InputError message={errors.username} />
                    </div>
                    <InputError message={errors.form} />
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Memproses…' : 'Buat akun'}
                    </Button>
                </>
            )}
        </Form>
    );
}
