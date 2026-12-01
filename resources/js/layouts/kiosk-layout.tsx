/**
 * Tata letak layar kios presensi (HR-11b, PRD-001 §22.2): layar penuh gelap tanpa menu, untuk PC/tablet di
 * ruang guru yang hanya menerima tap kartu.
 */
export default function KioskLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    return <div className="min-h-svh bg-slate-950 text-white">{children}</div>;
}
