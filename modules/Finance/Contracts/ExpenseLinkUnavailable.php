<?php

namespace Modules\Finance\Contracts;

use RuntimeException;

/** Pengeluaran tidak bisa ditautkan (tidak ada, belum direalisasi, kas lain, sisa kurang). Pesannya siap tampil. */
final class ExpenseLinkUnavailable extends RuntimeException {}
