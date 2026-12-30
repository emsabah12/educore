import type { Auth } from '@/types/auth';
import type { WorkContext } from '@/types/context';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            context: WorkContext | null;
            /** Petunjuk menu saja; setiap aksi tetap dicek di server. */
            permissions: string[];
            /** Petunjuk menu "Kelas saya" (AC-3d); halaman tetap dicek di server. */
            academic?: {
                myClasses: boolean;
                teachingDuty: boolean;
                isGuardian: boolean;
            };
            hr?: { isEmployee: boolean };
            /** Petunjuk menu "Kamar saya" (DM-3); halaman tetap dicek di server. */
            dormitory?: { myRooms: boolean };
            /** Petunjuk menu "Usaha saya" bagi orang mitra (PRD-015 MT-1b); halaman tetap dicek di server. */
            myBusiness?: {
                mine: boolean;
                manager: boolean;
                kinds: string[];
            };
            /** Petunjuk menu Sarpras → Aset bagi PIC ruangan (PRD-013 §6.4). */
            inventory?: { roomPic: boolean };
            /** Angka di ikon lonceng (PRD-016); null = tanpa konteks kerja. */
            unreadNotifications: number | null;
            sidebarOpen: boolean;
            /** Lebar menu samping (px) hasil tarik tepi; null = bawaan (UX-9). */
            sidebarWidth: number | null;
            [key: string]: unknown;
        };
    }
}
