import { Form, Head } from '@inertiajs/react';
import { AlertCircle, CheckCircle2 } from 'lucide-react';
import { useRef } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

/**
 * Halaman masuk. Prinsipnya:
 * - Isian berlabel jelas, isi otomatis browser (username & kata sandi), ikon mata untuk melihat kata sandi.
 * - Saat gagal: pesan ramah di dekat kata sandi, email/username TIDAK dikosongkan, kursor kembali ke
 *   kata sandi dengan isinya terseleksi (tinggal ketik ulang), dan getar halus di HP.
 * - Pesan gagal tidak membedakan "akun tidak ada" dan "kata sandi salah" (PRD-000 §6).
 */
export default function Login({ status, canResetPassword }: Props) {
    const passwordRef = useRef<HTMLInputElement>(null);

    const focusPasswordAfterError = () => {
        // Tunggu halaman selesai menampilkan pesan, lalu arahkan kursor ke kata sandi.
        requestAnimationFrame(() => {
            passwordRef.current?.focus();
            passwordRef.current?.select();
        });

        // Getar halus di HP (diabaikan diam-diam bila browser tidak mendukung).
        if (typeof navigator !== 'undefined' && 'vibrate' in navigator) {
            navigator.vibrate(60);
        }
    };

    return (
        <>
            <Head title="Masuk" />

            {status && (
                <p
                    role="status"
                    className="flex items-start gap-2 rounded-lg border border-emerald-600/30 bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200"
                >
                    <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                    {status}
                </p>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                onError={focusPasswordAfterError}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="login">Email atau username</Label>
                            <Input
                                id="login"
                                type="text"
                                name="login"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="username"
                                autoCapitalize="none"
                                autoCorrect="off"
                                spellCheck={false}
                                enterKeyHint="next"
                                aria-invalid={errors.login ? true : undefined}
                                placeholder="nama@contoh.sch.id atau username"
                            />
                        </div>

                        <div className="grid gap-2">
                            <div className="flex items-center">
                                <Label htmlFor="password">Kata sandi</Label>
                                {canResetPassword && (
                                    <TextLink
                                        href={request()}
                                        className="ml-auto text-sm"
                                        tabIndex={5}
                                    >
                                        Lupa kata sandi?
                                    </TextLink>
                                )}
                            </div>
                            <PasswordInput
                                ref={passwordRef}
                                id="password"
                                name="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                enterKeyHint="go"
                                aria-invalid={errors.login ? true : undefined}
                                aria-describedby={
                                    errors.login ? 'login-error' : undefined
                                }
                                placeholder="Kata sandi"
                            />
                            <InputError message={errors.password} />

                            {/* Pesan gagal masuk / terlalu banyak percobaan: dekat kata sandi, bukan di atas halaman. */}
                            {errors.login && (
                                <p
                                    id="login-error"
                                    role="alert"
                                    className="flex items-start gap-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"
                                >
                                    <AlertCircle className="mt-0.5 size-4 shrink-0" />
                                    {errors.login}
                                </p>
                            )}
                        </div>

                        <div className="flex items-center gap-3">
                            <Checkbox
                                id="remember"
                                name="remember"
                                tabIndex={3}
                            />
                            <Label htmlFor="remember">Ingat saya</Label>
                        </div>

                        <Button
                            type="submit"
                            className="h-11 w-full"
                            tabIndex={4}
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            {processing ? 'Memeriksa…' : 'Masuk'}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Masuk',
    description: 'Pakai email atau username dari admin lembaga Anda.',
    panelTitle: 'Selamat datang kembali',
};
