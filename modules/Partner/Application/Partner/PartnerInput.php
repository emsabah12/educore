<?php

namespace Modules\Partner\Application\Partner;

use Modules\Partner\Domain\PartnerException;

/**
 * Isian data mitra yang sudah dirapikan & diperiksa (PRD-015 §4).
 */
final readonly class PartnerInput
{
    private const PHONE_PATTERN = '/^\+?[0-9]{8,19}$/';

    private const ACCOUNT_PATTERN = '/^[0-9]{5,30}$/';

    /** Nama isian di audit; nilai tidak pernah dicatat untuk kolom kontak & rekening. */
    private const AUDIT_NAMES = [
        'name' => 'nama usaha',
        'contact_name' => 'penanggung jawab',
        'phone' => 'nomor HP',
        'bank_name' => 'bank',
        'account_number' => 'nomor rekening',
        'account_holder' => 'pemilik rekening',
        'address' => 'alamat',
        'email' => 'email',
        'note' => 'catatan',
    ];

    /**
     * @param  array<string, string|null>  $values
     */
    private function __construct(private array $values) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws PartnerException
     */
    public static function from(array $input): self
    {
        $phone = (string) preg_replace('/[\s.\-()]/', '', (string) self::text($input['phone'] ?? null));

        if (preg_match(self::PHONE_PATTERN, $phone) !== 1) {
            throw PartnerException::make('phone', 'Nomor HP wajib diisi, hanya angka (boleh diawali +), 8–19 digit.');
        }

        $account = (string) preg_replace('/[\s.\-]/', '', (string) self::text($input['account_number'] ?? null));

        if (preg_match(self::ACCOUNT_PATTERN, $account) !== 1) {
            throw PartnerException::make('account_number', 'Nomor rekening wajib diisi, hanya angka, 5–30 digit.');
        }

        $email = self::optional($input, 'email', 'Email', 150);

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw PartnerException::make('email', 'Format email tidak benar.');
        }

        return new self([
            'name' => self::required($input, 'name', 'Nama usaha', 100),
            'contact_name' => self::required($input, 'contact_name', 'Nama penanggung jawab', 100),
            'phone' => $phone,
            'bank_name' => self::required($input, 'bank_name', 'Nama bank', 60),
            'account_number' => $account,
            'account_holder' => self::required($input, 'account_holder', 'Nama pemilik rekening', 100),
            'address' => self::optional($input, 'address', 'Alamat', 300),
            'email' => $email === null ? null : mb_strtolower($email),
            'note' => self::optional($input, 'note', 'Catatan', 300),
        ]);
    }

    public function name(): string
    {
        return (string) $this->values['name'];
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return $this->values;
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function auditNames(array $columns): array
    {
        return array_values(array_intersect_key(self::AUDIT_NAMES, array_flip($columns)));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function required(array $input, string $field, string $label, int $max): string
    {
        return self::optional($input, $field, $label, $max) ?? throw PartnerException::make($field, "{$label} wajib diisi.");
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function optional(array $input, string $field, string $label, int $max): ?string
    {
        $value = self::text($input[$field] ?? null);

        if ($value !== null && mb_strlen($value) > $max) {
            throw PartnerException::make($field, "{$label} paling panjang {$max} karakter.");
        }

        return $value;
    }

    private static function text(mixed $value): ?string
    {
        $value = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        return $value === '' ? null : $value;
    }
}
