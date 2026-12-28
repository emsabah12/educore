<?php

namespace Modules\Partner\Domain\Partner;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Domain\Tenancy\BelongsToTenant;

/**
 * Mitra: pihak luar yang mengelola usaha di pesantren (PRD-015 §4). Bukan pegawai (OD-MT-01) dan bukan node pohon
 * lembaga (OD-MT-09); hubungannya dengan lembaga hanya lewat PartnerUnit.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $contact_name
 * @property string $phone
 * @property string $bank_name
 * @property string $account_number
 * @property string $account_holder
 * @property string|null $address
 * @property string|null $email
 * @property string|null $note
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Partner extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'pt_partners';

    protected $fillable = [
        'tenant_id', 'name', 'contact_name', 'phone', 'bank_name', 'account_number', 'account_holder',
        'address', 'email', 'note', 'is_active',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** Nomor rekening tersamar untuk pengguna yang hanya boleh melihat (PRD-015 §5 butir 3). */
    public function maskedAccountNumber(): string
    {
        return '****'.substr($this->account_number, -4);
    }
}
