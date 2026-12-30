<?php

namespace Modules\Core\Application\Notification;

/**
 * Hasil satu kiriman push (PRD-016 NT-1).
 */
enum PushResult
{
    case Sent;

    /** Perangkat sudah tidak berlaku (izin dicabut / browser dihapus): barisnya dihapus. */
    case Gone;

    /** Gagal sementara atau kunci salah: dicoba lagi oleh antrean. */
    case Failed;
}
