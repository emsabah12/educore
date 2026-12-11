<?php

namespace Modules\Core\Domain\Person\Exceptions;

use DomainException;

/**
 * Foto orang ditolak (PRD-012 KT-1): jenis/ukuran tidak sesuai atau gagal disimpan. Pesannya untuk pengguna.
 */
final class PersonPhotoException extends DomainException {}
