<?php

namespace Modules\Partner\Domain\Member;

/**
 * Peran orang di sebuah mitra (PRD-015 §4, §6.3). Bukan role Educore: tidak memberi permission apa pun.
 */
enum MemberRole: string
{
    case Manager = 'PENANGGUNG_JAWAB';
    case Staff = 'PEGAWAI';

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Penanggung jawab',
            self::Staff => 'Pegawai',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $role): array => ['value' => $role->value, 'label' => $role->label()], self::cases());
    }
}
