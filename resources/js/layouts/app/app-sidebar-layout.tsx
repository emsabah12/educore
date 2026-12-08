import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { MobileBottomNav } from '@/components/mobile-bottom-nav';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            {/* --bottom-nav-height: ruang menu bawah HP (UX-7); bilah tombol sticky di halaman ikut naik. */}
            <AppContent
                variant="sidebar"
                className="min-w-0 overflow-x-clip pb-[var(--bottom-nav-height)] [--bottom-nav-height:calc(4rem+env(safe-area-inset-bottom))] md:[--bottom-nav-height:0px]"
            >
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {children}
            </AppContent>
            <MobileBottomNav />
        </AppShell>
    );
}
