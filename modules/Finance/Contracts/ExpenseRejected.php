<?php

namespace Modules\Finance\Contracts;

use DomainException;

/** Pengajuan pengeluaran dari modul lain ditolak Finance. Pesannya siap tampil. */
final class ExpenseRejected extends DomainException {}
