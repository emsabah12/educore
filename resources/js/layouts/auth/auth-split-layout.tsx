import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const APP_NAME = import.meta.env.VITE_APP_NAME || 'Educore';

/**
 * Tata letak halaman akun (masuk, lupa/atur ulang/ganti kata sandi, 2FA): panel identitas + form.
 *
 * - Desktop: panel identitas biru di kiri, form di kanan.
 * - HP: panel menyusut jadi kepala ringkas, form langsung terlihat tanpa menggulir.
 *
 * Warna panel `primary` (#4A5AE6, kontras teks putih 5,4:1); tanpa gradasi (BRAND-001 §4). Tanda E logo di atas
 * kotak putih supaya batang birunya tetap terlihat di panel biru.
 */
export default function AuthSplitLayout({
    children,
    title,
    description,
    panelTitle = 'Satu aplikasi untuk seluruh yayasan',
}: AuthLayoutProps & { panelTitle?: string }) {
    return (
        <div className="flex min-h-svh flex-col bg-background lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
            <aside className="relative isolate overflow-hidden bg-primary px-6 pt-6 pb-10 text-primary-foreground lg:flex lg:flex-col lg:justify-between lg:p-12">
                {/* Ornamen lingkaran tipis; hanya hiasan. */}
                <span
                    aria-hidden
                    className="absolute -top-24 -right-24 -z-10 size-72 rounded-full border-[28px] border-white/10 lg:size-[28rem]"
                />
                <span
                    aria-hidden
                    className="absolute -bottom-32 -left-20 -z-10 hidden size-80 rounded-full bg-white/5 lg:block"
                />

                <Link
                    href={home()}
                    className="inline-flex items-center gap-2.5 rounded-md font-semibold focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                >
                    <span className="flex size-9 items-center justify-center rounded-lg bg-white">
                        <AppLogoIcon className="h-6 w-auto text-[#3D3D39]" />
                    </span>
                    {APP_NAME}
                </Link>

                <div className="mt-5 max-w-md lg:mt-0">
                    <p className="text-2xl leading-tight font-semibold text-balance lg:text-[2.5rem]">
                        {panelTitle}
                    </p>
                    <p className="mt-2 text-sm text-white/90 lg:mt-4 lg:text-base">
                        Kepegawaian, akademik, keuangan, dan asrama dalam satu
                        tempat.
                    </p>
                </div>

                <p className="hidden text-sm text-white/90 lg:block">
                    Tertata dari yayasan sampai kelas.
                </p>
            </aside>

            {/* Di HP, form naik sedikit menutupi panel supaya terasa satu kesatuan. */}
            <main className="relative -mt-4 flex flex-1 justify-center rounded-t-2xl bg-background px-6 pt-8 pb-10 lg:mt-0 lg:items-center lg:rounded-none lg:px-12">
                <div className="w-full max-w-sm space-y-6">
                    <div className="space-y-1.5">
                        <h1 className="text-2xl leading-tight font-semibold">
                            {title}
                        </h1>
                        {description && (
                            <p className="text-sm text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
