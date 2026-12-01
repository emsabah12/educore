import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import KioskLayout from '@/layouts/kiosk-layout';
import PrintLayout from '@/layouts/print-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'EduCore';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // Halaman pemilihan konteks kerja memakai tampilan kartu yang sama dengan login.
            case name.startsWith('auth/'):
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

// This will set light / dark mode on load...
initializeTheme();
