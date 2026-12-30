import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import AuthSplitLayout from '@/layouts/auth/auth-split-layout';
import KioskLayout from '@/layouts/kiosk-layout';
import PrintLayout from '@/layouts/print-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { watchInstallPrompt } from '@/lib/pwa';

const appName = import.meta.env.VITE_APP_NAME || 'EduCore';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // Halaman akun (masuk, kata sandi, 2FA): panel identitas + form; di HP panel jadi kepala ringkas.
            case name.startsWith('auth/'):
                return AuthSplitLayout;
            // Pemilihan konteks kerja memakai tampilan kartu sederhana.
            case name.startsWith('context/'):
            // Halaman publik tanpa login (mis. cek keaslian kuitansi dari QR, UX-4a).
            case name.startsWith('public/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            // Layar kios presensi tap kartu (HR-11b): layar penuh tanpa menu.
            case name.startsWith('kiosk/'):
                return KioskLayout;
            // Halaman cetak (mis. rapor): tanpa menu & kepala aplikasi.
            case name.startsWith('print/'):
                return PrintLayout;
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// PRD-016 NT-1: tangkap tawaran pasang ke layar utama sejak awal.
watchInstallPrompt();

// This will set light / dark mode on load...
initializeTheme();
