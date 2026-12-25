<?php

namespace Modules\Dormitory\Contracts;

use RuntimeException;

/** Inventaris asrama tidak bisa disatukan: asrama tidak ditemukan, sudah disatukan, atau daftar barangnya berubah. */
final class DormitoryInventoryUnavailable extends RuntimeException {}
