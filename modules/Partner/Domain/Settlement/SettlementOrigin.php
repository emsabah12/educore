<?php

namespace Modules\Partner\Domain\Settlement;

/** Siapa yang memulai pembayaran hak mitra (PRD-015 §7.2). */
enum SettlementOrigin: string
{
    /** Penarikan yang diajukan mitra; diperiksa kasir dulu (MT-5). */
    case Partner = 'MITRA';

    /** Dibuat bendahara untuk mitra yang tidak memakai akunnya (MT-2, §7.2 butir 9). */
    case Office = 'PESANTREN';
}
