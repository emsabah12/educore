import { ConfirmAction } from '@/components/confirm-action';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export type PartnerMemberRow = {
    id: string;
    name: string;
    login: string | null;
    role: string;
    role_label: string;
    start_on: string;
    end_on: string | null;
    can_reset: boolean;
};

const formatDate = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

/**
 * Daftar orang mitra (PRD-015 §6.2), dipakai halaman Mitra (Admin Yayasan) dan Usaha saya (penanggung jawab).
 * `baseUrl` = alamat aksi, mis. `/usaha-saya/pegawai`.
 */
export function PartnerMembers({
    members,
    baseUrl,
    emptyText,
    showRole = false,
}: {
    members: PartnerMemberRow[];
    baseUrl: string;
    emptyText: string;
    showRole?: boolean;
}) {
    if (members.length === 0) {
        return <p className="p-4 text-sm text-muted-foreground">{emptyText}</p>;
    }

    return (
        <ul className="divide-y">
            {members.map((member) => (
                <li
                    key={member.id}
                    className="flex flex-wrap items-center justify-between gap-3 p-4"
                >
                    <div className="min-w-0 space-y-1">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <span
                                className={
                                    'font-medium break-words ' +
                                    (member.end_on
                                        ? 'text-muted-foreground'
                                        : '')
                                }
                            >
                                {member.name}
                            </span>
                            {showRole && (
                                <Badge variant="secondary">
                                    {member.role_label}
                                </Badge>
                            )}
                            {member.end_on && (
                                <Badge variant="outline">Berakhir</Badge>
                            )}
                        </div>
                        <p className="text-sm break-words text-muted-foreground">
                            {member.login ?? 'Tanpa akun'} · sejak{' '}
                            {formatDate(member.start_on)}
                            {member.end_on &&
                                ` s.d. ${formatDate(member.end_on)}`}
                        </p>
                    </div>
                    {!member.end_on && (
                        <div className="flex flex-wrap gap-2">
                            {member.can_reset && (
                                <ConfirmAction
                                    trigger={
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                        >
                                            Atur ulang sandi
                                        </Button>
                                    }
                                    title={`Atur ulang kata sandi ${member.name}?`}
                                    description="Kata sandi lama langsung tidak berlaku dan sesi login lamanya diakhiri. Kata sandi sementara yang baru tampil satu kali."
                                    action={`${baseUrl}/${member.id}/atur-ulang-sandi`}
                                    confirmLabel="Atur ulang"
                                    destructive={false}
                                    errorBag={`member-reset-${member.id}`}
                                />
                            )}
                            <ConfirmAction
                                trigger={
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                    >
                                        Akhiri
                                    </Button>
                                }
                                title={`Akhiri akses ${member.name}?`}
                                description="Menu Usaha saya langsung hilang dari akunnya. Riwayatnya tetap tersimpan."
                                action={`${baseUrl}/${member.id}/akhiri`}
                                confirmLabel="Ya, akhiri"
                                errorBag={`member-end-${member.id}`}
                            />
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
