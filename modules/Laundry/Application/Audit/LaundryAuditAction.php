<?php

namespace Modules\Laundry\Application\Audit;

/**
 * Aksi modul Laundry di audit log (PRD-014 §10). Isi alasan tidak pernah dicatat.
 */
final class LaundryAuditAction
{
    public const SUBJECT_PARTICIPANT = 'laundry_participant';

    public const SUBJECT_ORGANIZATION = 'organization';

    public const PARTICIPANT_ADDED = 'laundry.participant_added';

    public const PARTICIPANT_SWITCHED = 'laundry.participant_switched';

    public const PARTICIPANT_STOPPED = 'laundry.participant_stopped';

    public const PARTICIPANT_CANCELLED = 'laundry.participant_cancelled';

    public const PARTICIPANT_CLOSED = 'laundry.participant_closed';

    public const PARTICIPANTS_IMPORTED = 'laundry.participants_imported';

    public const FEE_SET = 'laundry.fee_set';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::PARTICIPANT_ADDED => 'Peserta laundry ditambahkan',
            self::PARTICIPANT_SWITCHED => 'Mitra laundry peserta diganti',
            self::PARTICIPANT_STOPPED => 'Peserta laundry berhenti',
            self::PARTICIPANT_CANCELLED => 'Peserta laundry dibatalkan',
            self::PARTICIPANT_CLOSED => 'Peserta laundry berakhir karena pendaftaran ditutup',
            self::PARTICIPANTS_IMPORTED => 'Peserta laundry diimpor',
            self::FEE_SET => 'Tarif & fee laundry diatur',
        ];
    }
}
