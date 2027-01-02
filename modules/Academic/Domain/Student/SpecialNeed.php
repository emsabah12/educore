<?php

namespace Modules\Academic\Domain\Student;

/** Kebutuhan khusus siswa; kodenya sama dengan formulir F-PD Dapodik (PRD-002 §29.2). */
enum SpecialNeed: string
{
    case None = 'TIDAK';
    case Blind = 'A';
    case Deaf = 'B';
    case MildIntellectual = 'C';
    case ModerateIntellectual = 'C1';
    case MildPhysical = 'D';
    case ModeratePhysical = 'D1';
    case Emotional = 'E';
    case Speech = 'F';
    case Multiple = 'G';
    case Hyperactive = 'H';
    case Gifted = 'I';
    case Talented = 'J';
    case LearningDifficulty = 'K';
    case Drugs = 'N';
    case Indigo = 'O';
    case DownSyndrome = 'P';
    case Autism = 'Q';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Tidak ada',
            self::Blind => 'Netra (A)',
            self::Deaf => 'Rungu (B)',
            self::MildIntellectual => 'Grahita ringan (C)',
            self::ModerateIntellectual => 'Grahita sedang (C1)',
            self::MildPhysical => 'Daksa ringan (D)',
            self::ModeratePhysical => 'Daksa sedang (D1)',
            self::Emotional => 'Laras (E)',
            self::Speech => 'Wicara (F)',
            self::Multiple => 'Tuna ganda (G)',
            self::Hyperactive => 'Hiperaktif (H)',
            self::Gifted => 'Cerdas istimewa (I)',
            self::Talented => 'Bakat istimewa (J)',
            self::LearningDifficulty => 'Kesulitan belajar (K)',
            self::Drugs => 'Narkoba (N)',
            self::Indigo => 'Indigo (O)',
            self::DownSyndrome => 'Down syndrome (P)',
            self::Autism => 'Autis (Q)',
        };
    }
}
