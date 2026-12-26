<?php

namespace Modules\Finance\Contracts;

use RuntimeException;

/** Jurnal dari modul lain ditolak Pembukuan (belum aktif, periode terkunci, akun tidak sah, tidak seimbang). Pesan siap tampil. */
final class LedgerPostingRejected extends RuntimeException {}
