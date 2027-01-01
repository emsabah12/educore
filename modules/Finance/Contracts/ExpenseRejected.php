<?php

namespace Modules\Finance\Contracts;

use DomainException;

/**
 * Pengajuan pengeluaran dari modul lain ditolak Finance, atau modul pemiliknya menolak pembatalan realisasinya
 * (dilempar pendengar LinkedExpenseChanged). Pesannya siap tampil.
 */
final class ExpenseRejected extends DomainException {}
