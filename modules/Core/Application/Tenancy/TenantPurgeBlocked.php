<?php

namespace Modules\Core\Application\Tenancy;

use RuntimeException;

/**
 * Pembersihan yayasan tidak bisa dijalankan dengan aman (tabel tak dikenal, siklus foreign key, bukan PostgreSQL).
 * Dilempar SEBELUM ada data yang dihapus.
 */
final class TenantPurgeBlocked extends RuntimeException {}
