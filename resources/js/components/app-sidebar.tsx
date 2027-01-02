import { Link, usePage } from '@inertiajs/react';
import {
    AlarmClock,
    ArrowRightLeft,
    Award,
    Banknote,
    BedDouble,
    BookOpen,
    BookOpenCheck,
    BookText,
    Boxes,
    Calculator,
    CalendarCheck,
    CalendarCog,
    CalendarDays,
    CalendarClock,
    CalendarRange,
    ChartColumn,
    ChartPie,
    CircleAlert,
    ClipboardCheck,
    ClipboardList,
    ClipboardPen,
    Clock,
    Coins,
    CreditCard,
    DoorOpen,
    FileClock,
    FileSpreadsheet,
    FileBarChart,
    FileText,
    FolderTree,
    Gauge,
    GraduationCap,
    HeartHandshake,
    HandCoins,
    MessageSquareWarning,
    Grid3x3,
    Handshake,
    Heart,
    IdCard,
    Landmark,
    LayoutDashboard,
    LayoutGrid,
    ListChecks,
    MapPin,
    MessageCircle,
    Network,
    Nfc,
    Package,
    PackageOpen,
    PackagePlus,
    Percent,
    PiggyBank,
    Plane,
    Receipt,
    ReceiptText,
    Scale,
    School,
    ScrollText,
    Sheet,
    ShieldAlert,
    ShieldCheck,
    SlidersHorizontal,
    Smartphone,
    Store,
    WashingMachine,
    Tags,
    Trash2,
    TrendingDown,
    TriangleAlert,
    Wrench,
    UserCheck,
    UserMinus,
    UserSearch,
    Users,
    UsersRound,
    Wallet,
    Vault,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { ContextSwitcher } from '@/components/context-switcher';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavGroup, NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Beranda',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

// Menu hanya petunjuk; setiap halaman tetap dicek ulang di server (PRD-000 §7.1).
const organizationsNavItem: NavItem = {
    title: 'Lembaga',
    href: '/lembaga',
    icon: Network,
};

const dormitoriesNavItem: NavItem = {
    title: 'Asrama',
    href: '/asrama',
    icon: BedDouble,
};

const mutationsNavItem: NavItem = {
    title: 'Mutasi',
    href: '/asrama/mutasi',
    icon: ArrowRightLeft,
};

const permitsNavItem: NavItem = {
    title: 'Perizinan',
    href: '/asrama/izin',
    icon: DoorOpen,
};

const visitsNavItem: NavItem = {
    title: 'Kunjungan',
    href: '/asrama/kunjungan',
    icon: Users,
};

const violationsNavItem: NavItem = {
    title: 'Pelanggaran',
    href: '/asrama/pelanggaran',
    icon: ShieldAlert,
};

const inventoryNavItem: NavItem = {
    title: 'Inventaris',
    href: '/asrama/inventaris',
    icon: ClipboardList,
};

const overflowNavItem: NavItem = {
    title: 'Kelebihan muatan',
    href: '/asrama/kelebihan-muatan',
    icon: TriangleAlert,
};

const residentsNavItem: NavItem = {
    title: 'Penghuni',
    href: '/asrama/penghuni',
    icon: UsersRound,
};

const dormitoryAttendanceNavItem: NavItem = {
    title: 'Absen asrama',
    href: '/asrama/absen',
    icon: ClipboardCheck,
};

const occupancyReportNavItem: NavItem = {
    title: 'Laporan hunian',
    href: '/asrama/laporan',
    icon: ChartColumn,
};

const whatsappMonitorNavItem: NavItem = {
    title: 'Pemantauan WhatsApp',
    href: '/pemantauan-whatsapp',
    icon: MessageCircle,
};

const auditNavItem: NavItem = {
    title: 'Log audit',
    href: '/audit',
    icon: ScrollText,
};

const employeesNavItem: NavItem = {
    title: 'Pegawai',
    href: '/pegawai',
    icon: Users,
};

const hrCatalogNavItem: NavItem = {
    title: 'Katalog SDM',
    href: '/pegawai/katalog',
    icon: Tags,
};

const leaveSettingsNavItem: NavItem = {
    title: 'Pengaturan cuti & presensi',
    href: '/pegawai/cuti/pengaturan',
    icon: CalendarCog,
};

const leavesNavItem: NavItem = {
    title: 'Kelola cuti',
    href: '/pegawai/cuti',
    icon: CalendarRange,
};

const myAttendanceNavItem: NavItem = {
    title: 'Presensi saya',
    href: '/presensi-saya',
    icon: Clock,
};

const attendanceSheetNavItem: NavItem = {
    title: 'Presensi pegawai',
    href: '/pegawai/presensi',
    icon: UserCheck,
};

const myLeaveNavItem: NavItem = {
    title: 'Cuti saya',
    href: '/cuti-saya',
    icon: Plane,
};

/** Untuk saya → Permintaan barang (PRD-013 §8.5): pegawai aktif minta barang habis pakai. */
const mySupplyRequestsNavItem: NavItem = {
    title: 'Permintaan barang',
    href: '/permintaan-barang',
    icon: PackageOpen,
};

/** Untuk saya → Lapor kerusakan (PRD-013 §10.4, IV-6a): pegawai aktif melaporkan aset lembaganya yang rusak. */
const myDamageReportsNavItem: NavItem = {
    title: 'Lapor kerusakan',
    href: '/lapor-kerusakan',
    icon: TriangleAlert,
};

const myDocumentsNavItem: NavItem = {
    title: 'Dokumen saya',
    href: '/dokumen-saya',
    icon: FileText,
};

const myPayNavItem: NavItem = {
    title: 'Gaji saya',
    href: '/gaji-saya',
    icon: HandCoins,
};

const myTrainingsNavItem: NavItem = {
    title: 'Pelatihan saya',
    href: '/pelatihan-saya',
    icon: Award,
};

const trainingsNavItem: NavItem = {
    title: 'Pelatihan pegawai',
    href: '/pegawai/pelatihan',
    icon: Award,
};

const myPerformanceNavItem: NavItem = {
    title: 'Kinerja saya',
    href: '/kinerja-saya',
    icon: Gauge,
};

const recruitmentNavItem: NavItem = {
    title: 'Rekrutmen',
    href: '/pegawai/rekrutmen',
    icon: UserSearch,
};

const performanceNavItem: NavItem = {
    title: 'Penilaian kinerja',
    href: '/pegawai/kinerja',
    icon: Gauge,
};

const offboardingNavItem: NavItem = {
    title: 'Pegawai keluar',
    href: '/pegawai/keluar',
    icon: UserMinus,
};

const disciplineNavItem: NavItem = {
    title: 'Disiplin pegawai',
    href: '/pegawai/disiplin',
    icon: ShieldAlert,
};

const expiringDocumentsNavItem: NavItem = {
    title: 'Dokumen akan habis',
    href: '/pegawai/dokumen/akan-habis',
    icon: FileClock,
};

const payrollEmployeesNavItem: NavItem = {
    title: 'Gaji pegawai',
    href: '/pegawai/gaji',
    icon: Banknote,
};

const payrollRecapNavItem: NavItem = {
    title: 'Rekap gaji',
    href: '/pegawai/gaji/rekap',
    icon: Calculator,
};

const payrollSettingsNavItem: NavItem = {
    title: 'Pengaturan gaji',
    href: '/pegawai/gaji/pengaturan',
    icon: Wallet,
};

const leaveApprovalsNavItem: NavItem = {
    title: 'Persetujuan cuti',
    href: '/persetujuan-cuti',
    icon: ClipboardCheck,
};

const academicDashboardNavItem: NavItem = {
    title: 'Dashboard akademik',
    href: '/akademik/dashboard',
    icon: ChartPie,
};

const agendaNavItem: NavItem = {
    title: 'Agenda akademik',
    href: '/akademik/agenda',
    icon: CalendarDays,
};

// Master data orang tua/wali (PRD-002 §29.2).
const guardiansNavItem: NavItem = {
    title: 'Orang tua/wali',
    href: '/orang-tua',
    icon: HeartHandshake,
};

const studentsNavItem: NavItem = {
    title: 'Siswa',
    href: '/siswa',
    icon: GraduationCap,
};

const classesNavItem: NavItem = {
    title: 'Kelas',
    href: '/kelas',
    icon: School,
};

const subjectsNavItem: NavItem = {
    title: 'Mata pelajaran',
    href: '/akademik/mapel',
    icon: BookOpen,
};

// Tabel jadwal mingguan per kelas (PRD-002 §28).
const scheduleBoardNavItem: NavItem = {
    title: 'Jadwal pelajaran',
    href: '/akademik/jadwal-pelajaran',
    icon: CalendarClock,
};

// Paket jam & slot per hari (PRD-002 §27.3).
const lessonSlotsNavItem: NavItem = {
    title: 'Jam pelajaran',
    href: '/akademik/jam-pelajaran',
    icon: AlarmClock,
};

// Periode jadwal khusus, mis. Ramadan (PRD-002 §27.2).
const schedulePeriodsNavItem: NavItem = {
    title: 'Jadwal khusus',
    href: '/akademik/jadwal-khusus',
    icon: CalendarRange,
};

// Menu "pilih kelas" (UX-10, PRD-000 §16): daftar kelas → halaman per kelas.
const classAttendanceNavItem: NavItem = {
    title: 'Presensi kelas',
    href: '/akademik/presensi-kelas',
    icon: ClipboardCheck,
};

const attendanceRecapNavItem: NavItem = {
    title: 'Rekap presensi',
    href: '/akademik/rekap-presensi',
    icon: ChartColumn,
};

// Master data (UX-12, PRD-000 §18): pendaftaran kartu RFID/e-KTP presensi.
const studentCardsNavItem: NavItem = {
    title: 'Kartu RFID siswa',
    href: '/akademik/kartu-siswa',
    icon: Nfc,
};

const employeeCardsNavItem: NavItem = {
    title: 'Kartu RFID pegawai',
    href: '/pegawai/presensi/kartu',
    icon: Nfc,
};

// Master data (PRD-012 KT-2): cetak kartu identitas berfoto + QR cek keaslian.
const idCardsNavItem = (href: string): NavItem => ({
    title: 'Cetak kartu',
    href,
    icon: IdCard,
});

const yearEndNavItem: NavItem = {
    title: 'Proses akhir tahun',
    href: '/akademik/akhir-tahun',
    icon: CalendarCheck,
};

const ledgerNavItem: NavItem = {
    title: 'Leger nilai',
    href: '/akademik/leger',
    icon: Sheet,
};

const reportCardsNavItem: NavItem = {
    title: 'Rapor',
    href: '/akademik/rapor',
    icon: FileText,
};

const myRoomsNavItem: NavItem = {
    title: 'Kamar saya',
    href: '/kamar-saya',
    icon: BedDouble,
};

const myBusinessNavItem: NavItem = {
    title: 'Usaha saya',
    href: '/usaha-saya',
    icon: Store,
};

const myComplaintsNavItem: NavItem = {
    title: 'Komplain',
    href: '/usaha-saya/komplain',
    icon: MessageSquareWarning,
};

const mySettlementsNavItem: NavItem = {
    title: 'Saldo & penarikan',
    href: '/usaha-saya/settlement',
    icon: HandCoins,
};

const myLaundryCardsNavItem: NavItem = {
    title: 'Kartu Laundri',
    href: '/usaha-saya/kartu-laundri',
    icon: Grid3x3,
};

const myLaundryNavItem: NavItem = {
    title: 'Peserta laundry',
    href: '/usaha-saya/peserta-laundry',
    icon: WashingMachine,
};

const myClassesNavItem: NavItem = {
    title: 'Kelas saya',
    href: '/kelas-saya',
    icon: ClipboardList,
};

const myChildrenNavItem: NavItem = {
    title: 'Anak saya',
    href: '/anak-saya',
    icon: Heart,
};

const teachingNavItem: NavItem = {
    title: 'Presensi mengajar',
    href: '/akademik/presensi-mengajar',
    icon: ClipboardPen,
};

const academicCalendarNavItem: NavItem = {
    // Semula "Kalender akademik"; diganti agar tidak tertukar dengan Agenda akademik (PRD-002 §6).
    title: 'Pengaturan akademik',
    href: '/akademik/kalender',
    icon: CalendarDays,
};

const cashierNavItem: NavItem = {
    title: 'Kasir',
    href: '/keuangan/kasir',
    icon: CreditCard,
};

const cashierSessionsNavItem: NavItem = {
    title: 'Sesi kasir',
    href: '/keuangan/sesi-kasir',
    icon: Vault,
};

const savingsNavItem: NavItem = {
    title: 'Tabungan',
    href: '/keuangan/tabungan',
    icon: PiggyBank,
};

const onlinePaymentsNavItem: NavItem = {
    title: 'Pembayaran online',
    href: '/keuangan/pembayaran-online',
    icon: Smartphone,
};

const arrearsNavItem: NavItem = {
    title: 'Tunggakan',
    href: '/keuangan/tunggakan',
    icon: CircleAlert,
};

const receiptRecapNavItem: NavItem = {
    title: 'Rekap penerimaan',
    href: '/keuangan/rekap-penerimaan',
    icon: ChartColumn,
};

const cashNavItem: NavItem = {
    title: 'Kas',
    href: '/keuangan/kas',
    icon: Landmark,
};

const expensesNavItem: NavItem = {
    title: 'Pengeluaran',
    href: '/keuangan/pengeluaran',
    icon: ReceiptText,
};

const cashReportNavItem: NavItem = {
    title: 'Laporan kas',
    href: '/keuangan/laporan-kas',
    icon: ChartPie,
};

const cashCategoriesNavItem: NavItem = {
    title: 'Kategori kas',
    href: '/keuangan/kategori-kas',
    icon: FolderTree,
};

const invoicesNavItem: NavItem = {
    title: 'Tagihan',
    href: '/keuangan/tagihan',
    icon: Receipt,
};

const discountsNavItem: NavItem = {
    title: 'Potongan siswa',
    href: '/keuangan/potongan',
    icon: Percent,
};

const financeSettingsNavItem: NavItem = {
    title: 'Pengaturan keuangan',
    href: '/keuangan/pengaturan',
    icon: Coins,
};

const journalsNavItem: NavItem = {
    title: 'Jurnal',
    href: '/keuangan/pembukuan/jurnal',
    icon: BookText,
};

const generalLedgerNavItem: NavItem = {
    title: 'Buku besar',
    href: '/keuangan/pembukuan/buku-besar',
    icon: BookOpenCheck,
};

const trialBalanceNavItem: NavItem = {
    title: 'Neraca saldo',
    href: '/keuangan/pembukuan/neraca-saldo',
    icon: Scale,
};

const statementsNavItem: NavItem = {
    title: 'Laporan keuangan',
    href: '/keuangan/pembukuan/laporan',
    icon: FileSpreadsheet,
};

const reconciliationNavItem: NavItem = {
    title: 'Cek kecocokan',
    href: '/keuangan/pembukuan/cek-kecocokan',
    icon: ListChecks,
};

const ledgerSettingsNavItem: NavItem = {
    title: 'Pengaturan pembukuan',
    href: '/keuangan/pembukuan/pengaturan',
    icon: SlidersHorizontal,
};

const platformNavItem: NavItem = {
    title: 'Panel platform',
    href: '/platform',
    icon: ShieldCheck,
};

/**
 * Pintasan menu bawah HP (PRD-000 §13, UX-7): urutan prioritas; diambil 3 pertama yang memang ada di menu
 * samping pengguna (aturan izin sama, tidak ada akses baru).
 */
/** Sarpras → Dashboard & Laporan (PRD-013 §13, IV-9; OD-IV-42, OD-IV-44: pemegang izin lihat). */
const inventoryDashboardNavItem: NavItem = {
    title: 'Dashboard',
    href: '/sarpras/dashboard',
    icon: LayoutDashboard,
};

const inventoryReportsNavItem: NavItem = {
    title: 'Laporan',
    href: '/sarpras/laporan/ringkasan',
    icon: FileBarChart,
};

/** PIC ruangan tanpa izin lihat: hanya KIR ruangannya (PRD-013 §13.8, IV-9b). */
const inventoryRoomCardsNavItem: NavItem = {
    title: 'Kartu inventaris ruangan',
    href: '/sarpras/laporan/kir',
    icon: FileBarChart,
};

const inventoryCategoriesNavItem: NavItem = {
    title: 'Kategori barang',
    href: '/sarpras/kategori',
    icon: Tags,
};

const inventoryAssetsNavItem: NavItem = {
    title: 'Aset',
    href: '/sarpras/aset',
    icon: Package,
};

const inventoryReceiptsNavItem: NavItem = {
    title: 'Penerimaan barang',
    href: '/sarpras/penerimaan',
    icon: PackagePlus,
};

const inventoryStockNavItem: NavItem = {
    title: 'Stok habis pakai',
    href: '/sarpras/stok',
    icon: Boxes,
};

const inventoryTransfersNavItem: NavItem = {
    title: 'Mutasi',
    href: '/sarpras/mutasi',
    icon: ArrowRightLeft,
};

/** Sarpras → Peminjaman (PRD-013 §9, IV-5). */
const inventoryLoansNavItem: NavItem = {
    title: 'Peminjaman',
    href: '/sarpras/peminjaman',
    icon: HandCoins,
};

/** Sarpras → Kerusakan & perawatan (PRD-013 §10, IV-6). */
const inventoryDamageNavItem: NavItem = {
    title: 'Kerusakan & perawatan',
    href: '/sarpras/kerusakan',
    icon: Wrench,
};

/** Sarpras → Stok opname (PRD-013 §12, IV-8). PIC ruangan juga melihatnya (mengisi lembar ruangannya). */
const inventoryStocktakesNavItem: NavItem = {
    title: 'Stok opname',
    href: '/sarpras/opname',
    icon: ClipboardCheck,
};

/** Sarpras → Penghapusan (PRD-013 §11, IV-7). */
const inventoryWriteoffsNavItem: NavItem = {
    title: 'Penghapusan',
    href: '/sarpras/penghapusan',
    icon: Trash2,
};

/** Sarpras → Penyusutan (PRD-013 §18.4, IV-14b): pemegang buku memproses; petugas Sarpras melihat. */
const inventoryDepreciationNavItem: NavItem = {
    title: 'Penyusutan',
    href: '/sarpras/penyusutan',
    icon: TrendingDown,
};

/** Pengaturan → Sarpras (PRD-013 §11.2 butir 7, IV-7b): batas persetujuan penghapusan. */
const inventorySettingsNavItem: NavItem = {
    title: 'Pengaturan Sarpras',
    href: '/sarpras/pengaturan',
    icon: SlidersHorizontal,
};

/** Laundry (PRD-014 LD-1, LD-2). */
const laundryParticipantsNavItem: NavItem = {
    title: 'Peserta laundry',
    href: '/laundry/peserta',
    icon: WashingMachine,
};

const laundryCardsNavItem: NavItem = {
    title: 'Kartu Laundri',
    href: '/laundry/kartu',
    icon: Grid3x3,
};

const laundryReportsNavItem: NavItem = {
    title: 'Laporan laundry',
    href: '/laundry/laporan',
    icon: ChartColumn,
};

const laundryTariffsNavItem: NavItem = {
    title: 'Tarif laundry',
    href: '/laundry/tarif',
    icon: Tags,
};

/** Mitra (PRD-015 MT-1a): pihak luar yang mengelola usaha di pesantren, mis. laundry. */
const partnerComplaintsNavItem: NavItem = {
    title: 'Komplain mitra',
    href: '/mitra/komplain',
    icon: MessageSquareWarning,
};

const partnerSettlementsNavItem: NavItem = {
    title: 'Penarikan mitra',
    href: '/mitra/settlement',
    icon: HandCoins,
};

/** MT-5: kasir memeriksa penarikan yang diajukan mitra. */
const partnerWithdrawalsNavItem: NavItem = {
    title: 'Periksa penarikan',
    href: '/mitra/penarikan',
    icon: ClipboardCheck,
};

const partnerPayablesNavItem: NavItem = {
    title: 'Daftar utang mitra',
    href: '/mitra/utang',
    icon: Scale,
};

const partnersNavItem: NavItem = {
    title: 'Data mitra',
    href: '/mitra',
    icon: Handshake,
};

const inventoryLocationsNavItem: NavItem = {
    title: 'Lokasi & PIC ruangan',
    href: '/sarpras/lokasi',
    icon: MapPin,
};

export const bottomNavShortcuts: { item: NavItem; label: string }[] = [
    { item: myChildrenNavItem, label: 'Anak saya' },
    { item: myClassesNavItem, label: 'Kelas saya' },
    { item: myRoomsNavItem, label: 'Kamar saya' },
    { item: myBusinessNavItem, label: 'Usaha saya' },
    { item: cashierNavItem, label: 'Kasir' },
    { item: academicDashboardNavItem, label: 'Akademik' },
    { item: dormitoryAttendanceNavItem, label: 'Absen' },
    { item: attendanceSheetNavItem, label: 'Presensi' },
    { item: myAttendanceNavItem, label: 'Absen saya' },
    { item: studentsNavItem, label: 'Siswa' },
    { item: teachingNavItem, label: 'Mengajar' },
    { item: invoicesNavItem, label: 'Tagihan' },
    { item: employeesNavItem, label: 'Pegawai' },
    { item: myLeaveNavItem, label: 'Cuti saya' },
];

/** Beranda di menu bawah HP. */
export const homeNavItem: NavItem = mainNavItems[0];

/**
 * Menu berkelompok sesuai izin & lembaga kerja; dipakai menu samping dan menu bawah HP (satu aturan).
 */
export function useNavGroups(): NavGroup[] {
    const {
        auth,
        permissions,
        context,
        academic,
        hr,
        dormitory,
        inventory,
        myBusiness,
    } = usePage().props;
    // Halaman tingkat Yayasan (Katalog SDM, Pengaturan akademik, Log audit) hanya bisa dibuka dari lembaga kerja
    // "Seluruh Yayasan" (PRD-000 §6, §4.7). Di lembaga kerja lain menunya disembunyikan,
    // walaupun role tingkat Yayasan-nya terpasang.
    const atTenantLevel = context?.workspace.type === 'tenant';
    const when = (
        condition: boolean | undefined,
        items: NavItem[],
    ): NavItem[] => (condition ? items : []);

    // Menu berkelompok (pedoman tampilan UI-1); kelompok kosong tidak ditampilkan.
    const groups: NavGroup[] = [
        { key: 'home', items: mainNavItems },
        {
            key: 'mine',
            title: 'Untuk saya',
            items: [
                ...when(academic?.isGuardian, [myChildrenNavItem]),
                ...when(academic?.myClasses, [myClassesNavItem]),
                ...when(dormitory?.myRooms, [myRoomsNavItem]),
                ...when(myBusiness?.mine, [myBusinessNavItem]),
                ...when(myBusiness?.manager, [
                    mySettlementsNavItem,
                    myComplaintsNavItem,
                ]),
                ...when(myBusiness?.kinds.includes('LAUNDRY'), [
                    myLaundryNavItem,
                    myLaundryCardsNavItem,
                ]),
                ...when(hr?.isEmployee, [
                    myAttendanceNavItem,
                    myLeaveNavItem,
                    mySupplyRequestsNavItem,
                    myDamageReportsNavItem,
                    myDocumentsNavItem,
                    myTrainingsNavItem,
                    myPerformanceNavItem,
                    myPayNavItem,
                ]),
            ],
        },
        {
            // Master data (UX-10, UX-12; PRD-000 §16, §18): data induk siswa & pegawai + kartu RFID.
            key: 'master',
            title: 'Master data',
            items: [
                ...when(permissions.includes('academic.students.view'), [
                    studentsNavItem,
                ]),
                ...when(
                    permissions.includes('academic.students.view_personal'),
                    [guardiansNavItem],
                ),
                ...when(permissions.includes('hr.employees.view'), [
                    employeesNavItem,
                ]),
                ...when(permissions.includes('academic.classes.manage'), [
                    studentCardsNavItem,
                ]),
                ...when(permissions.includes('hr.attendance.manage'), [
                    employeeCardsNavItem,
                ]),
                ...when(
                    permissions.includes('academic.students.manage') ||
                        permissions.includes('hr.employees.manage'),
                    [
                        idCardsNavItem(
                            permissions.includes('academic.students.manage')
                                ? '/kartu/siswa'
                                : '/kartu/pegawai',
                        ),
                    ],
                ),
            ],
        },
        {
            key: 'academic',
            title: 'Akademik',
            items: [
                ...when(permissions.includes('academic.students.view'), [
                    academicDashboardNavItem,
                    agendaNavItem,
                    classesNavItem,
                    subjectsNavItem,
                    scheduleBoardNavItem,
                ]),
                ...when(permissions.includes('academic.classes.manage'), [
                    lessonSlotsNavItem,
                    schedulePeriodsNavItem,
                    classAttendanceNavItem,
                ]),
                ...when(permissions.includes('academic.students.view'), [
                    attendanceRecapNavItem,
                ]),
                ...when(permissions.includes('academic.students.view'), [
                    ledgerNavItem,
                    reportCardsNavItem,
                ]),
                ...when(permissions.includes('academic.classes.manage'), [
                    yearEndNavItem,
                ]),
                ...when(
                    permissions.includes('academic.teaching.manage') ||
                        academic?.teachingDuty,
                    [teachingNavItem],
                ),
            ],
        },
        {
            // Asrama (PRD-008 DM-1, DM-2).
            key: 'dormitory',
            title: 'Asrama',
            items: [
                ...when(permissions.includes('dormitory.facilities.view'), [
                    dormitoriesNavItem,
                ]),
                ...when(permissions.includes('dormitory.residents.view'), [
                    residentsNavItem,
                ]),
                ...when(
                    [
                        'dormitory.mutations.request',
                        'dormitory.mutations.approve',
                        'dormitory.mutations.emergency',
                    ].some((key) => permissions.includes(key)),
                    [mutationsNavItem],
                ),
                ...when(
                    [
                        'dormitory.permits.manage',
                        'dormitory.permits.approve',
                        'dormitory.residents.view',
                    ].some((key) => permissions.includes(key)),
                    [permitsNavItem],
                ),
                ...when(
                    permissions.includes('dormitory.visits.manage') ||
                        permissions.includes('dormitory.residents.view'),
                    [visitsNavItem],
                ),
                ...when(
                    permissions.includes('dormitory.violations.manage') ||
                        permissions.includes('dormitory.violations.cancel') ||
                        permissions.includes('dormitory.residents.view'),
                    [violationsNavItem],
                ),
                ...when(permissions.includes('dormitory.facilities.view'), [
                    inventoryNavItem,
                ]),
                ...when(
                    permissions.includes('dormitory.residents.manage') ||
                        permissions.includes('dormitory.overflow.approve'),
                    [overflowNavItem],
                ),
                ...when(
                    permissions.includes('dormitory.attendance.manage') ||
                        permissions.includes('dormitory.residents.view'),
                    [dormitoryAttendanceNavItem],
                ),
                ...when(permissions.includes('dormitory.residents.view'), [
                    occupancyReportNavItem,
                ]),
            ],
        },
        {
            key: 'hr',
            title: 'Kepegawaian',
            items: [
                ...when(permissions.includes('hr.attendance.manage'), [
                    attendanceSheetNavItem,
                ]),
                ...when(
                    permissions.includes('hr.leave.approve') ||
                        (atTenantLevel &&
                            permissions.includes('hr.leave.manage')),
                    [leaveApprovalsNavItem],
                ),
                ...when(
                    atTenantLevel && permissions.includes('hr.leave.manage'),
                    [leavesNavItem],
                ),
                ...when(
                    atTenantLevel &&
                        permissions.includes('hr.employees.manage'),
                    [
                        expiringDocumentsNavItem,
                        trainingsNavItem,
                        offboardingNavItem,
                    ],
                ),
                ...when(permissions.includes('hr.discipline.view'), [
                    disciplineNavItem,
                ]),
                ...when(permissions.includes('hr.performance.assess'), [
                    performanceNavItem,
                ]),
                ...when(permissions.includes('hr.recruitment.view'), [
                    recruitmentNavItem,
                ]),
                ...when(
                    atTenantLevel && permissions.includes('hr.payroll.manage'),
                    [payrollEmployeesNavItem, payrollRecapNavItem],
                ),
            ],
        },
        {
            key: 'billing',
            title: 'Keuangan siswa',
            items: [
                ...when(permissions.includes('finance.billing.view'), [
                    cashierNavItem,
                    invoicesNavItem,
                    arrearsNavItem,
                    receiptRecapNavItem,
                    onlinePaymentsNavItem,
                    discountsNavItem,
                ]),
                ...when(
                    permissions.includes('finance.cashier.operate') ||
                        permissions.includes('finance.cashier.verify'),
                    [cashierSessionsNavItem],
                ),
                // Tagihan santri lembaga/asrama saya, hanya lihat (PRD-003 §25.5, FN-10c).
                ...when(
                    !permissions.includes('finance.billing.view') &&
                        permissions.includes('finance.student_billing.view'),
                    [invoicesNavItem, arrearsNavItem],
                ),
                // Tabungan siswa (PRD-005 TB-2).
                ...when(permissions.includes('finance.savings.view'), [
                    savingsNavItem,
                ]),
            ],
        },
        {
            key: 'cash',
            title: 'Kas & pengeluaran',
            items: when(permissions.includes('finance.cash.view'), [
                cashNavItem,
                expensesNavItem,
                cashReportNavItem,
            ]),
        },
        {
            // Pembukuan (PRD-007 PB-1). Pengaturan hanya dari lembaga kerja "Seluruh Yayasan".
            key: 'ledger',
            title: 'Pembukuan',
            items: [
                ...when(permissions.includes('finance.ledger.view'), [
                    journalsNavItem,
                    generalLedgerNavItem,
                    trialBalanceNavItem,
                    statementsNavItem,
                    reconciliationNavItem,
                ]),
                ...when(
                    atTenantLevel &&
                        permissions.includes('finance.ledger.manage'),
                    [ledgerSettingsNavItem],
                ),
            ],
        },
        {
            // Sarpras (PRD-013 IV-2a): PIC ruangan melihat aset di ruangannya walau tanpa izin lihat inventaris.
            key: 'inventory',
            title: 'Sarpras',
            items: [
                ...when(permissions.includes('inventory.items.view'), [
                    inventoryDashboardNavItem,
                ]),
                ...when(
                    permissions.includes('inventory.items.view') ||
                        inventory?.roomPic,
                    // PIC ruangan juga melihat & mengajukan peminjaman barang ruangannya (IV-5b).
                    [
                        inventoryAssetsNavItem,
                        inventoryStockNavItem,
                        inventoryLoansNavItem,
                        // IV-6a: PIC ruangan melihat laporan kerusakan barang ruangannya.
                        inventoryDamageNavItem,
                        // IV-8a: PIC ruangan mengisi lembar opname ruangannya.
                        inventoryStocktakesNavItem,
                    ],
                ),
                ...when(permissions.includes('inventory.items.view'), [
                    inventoryReceiptsNavItem,
                    inventoryTransfersNavItem,
                    inventoryReportsNavItem,
                ]),
                ...when(
                    !permissions.includes('inventory.items.view') &&
                        Boolean(inventory?.roomPic),
                    [inventoryRoomCardsNavItem],
                ),
                // IV-7a: petugas & penyetuju penghapusan (PIC ruangan tidak).
                ...when(
                    permissions.includes('inventory.items.view') ||
                        permissions.includes('inventory.writeoff.approve'),
                    [inventoryWriteoffsNavItem],
                ),
                // IV-14b: pemegang buku tingkat Yayasan memproses penyusutan dari sini.
                ...when(
                    permissions.includes('inventory.items.view') ||
                        (atTenantLevel &&
                            permissions.includes('finance.ledger.manage')),
                    [inventoryDepreciationNavItem],
                ),
            ],
        },
        {
            // Mitra (PRD-015 MT-1a).
            key: 'partner',
            title: 'Mitra',
            items: [
                ...when(permissions.includes('partner.partners.view'), [
                    partnersNavItem,
                    partnerSettlementsNavItem,
                    partnerPayablesNavItem,
                ]),
                ...when(permissions.includes('partner.withdrawals.check'), [
                    partnerWithdrawalsNavItem,
                ]),
                ...when(
                    permissions.includes('partner.complaints.create') ||
                        permissions.includes('partner.complaints.manage'),
                    [partnerComplaintsNavItem],
                ),
            ],
        },
        {
            // Laundry (PRD-014 LD-1, LD-2).
            key: 'laundry',
            title: 'Laundry',
            items: [
                ...when(permissions.includes('laundry.participants.view'), [
                    laundryParticipantsNavItem,
                    laundryCardsNavItem,
                    laundryReportsNavItem,
                ]),
                ...when(permissions.includes('laundry.fees.manage'), [
                    laundryTariffsNavItem,
                ]),
            ],
        },
        {
            key: 'settings',
            title: 'Pengaturan',
            items: [
                ...when(permissions.includes('core.organizations.view'), [
                    organizationsNavItem,
                ]),
                ...when(
                    atTenantLevel && permissions.includes('hr.catalog.manage'),
                    [hrCatalogNavItem],
                ),
                ...when(
                    atTenantLevel && permissions.includes('hr.leave.manage'),
                    [leaveSettingsNavItem],
                ),
                ...when(
                    atTenantLevel && permissions.includes('hr.payroll.manage'),
                    [payrollSettingsNavItem],
                ),
                ...when(
                    atTenantLevel &&
                        permissions.includes('finance.settings.manage'),
                    [financeSettingsNavItem, cashCategoriesNavItem],
                ),
                ...when(
                    atTenantLevel &&
                        permissions.includes('academic.calendar.manage'),
                    [academicCalendarNavItem],
                ),
                // Sarpras (PRD-013 IV-1): kategori tingkat Yayasan; lokasi per lembaga.
                ...when(
                    atTenantLevel &&
                        permissions.includes('inventory.categories.manage'),
                    [inventoryCategoriesNavItem, inventorySettingsNavItem],
                ),
                ...when(permissions.includes('inventory.items.view'), [
                    inventoryLocationsNavItem,
                ]),
                ...when(
                    atTenantLevel &&
                        permissions.includes('core.settings.manage'),
                    [whatsappMonitorNavItem],
                ),
                ...when(
                    atTenantLevel && permissions.includes('core.audit.view'),
                    [auditNavItem],
                ),
                ...when(auth.user?.is_superadmin, [platformNavItem]),
            ],
        },
    ].filter((group) => group.items.length > 0);

    return groups;
}

export function AppSidebar() {
    const groups = useNavGroups();

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()}>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            {/* UX-8: di mode ikon semua ikon menu tampil, jadi isi harus tetap bisa digulir (bawaan shadcn: overflow-hidden). */}
            <SidebarContent className="[scrollbar-width:thin] group-data-[collapsible=icon]:overflow-auto group-data-[collapsible=icon]:overflow-x-hidden">
                <ContextSwitcher />
                <NavMain groups={groups} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>

            {/* UX-9: tepi kanan bisa ditarik untuk mengubah lebar / membuka-menciutkan menu. */}
            <SidebarRail />
        </Sidebar>
    );
}
