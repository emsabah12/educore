<?php

namespace Modules\Partner\Domain\Settlement;

/** Jawaban mitra atas penarikan yang sudah dibayar (PRD-015 §7.2 butir 6); null = belum menjawab. */
enum ReceiptStatus: string
{
    case Received = 'DITERIMA';
    case NotReceived = 'BELUM';
}
