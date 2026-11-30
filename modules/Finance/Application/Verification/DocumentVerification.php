<?php

namespace Modules\Finance\Application\Verification;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Finance\Domain\Savings\SavingsEntryKind;
use stdClass;

/**
 * Cek keaslian kuitansi & slip tabungan lewat QR (UX-4a, STATUS § Usulan UX-3 butir 3).
 *
 * - Setiap kuitansi (`fn_payments`) dan slip tabungan (`fn_savings_entries`) punya `verify_token` acak 32 heksadesimal
 *   (dibuat database). QR di halaman cetak berisi tautan `/cek/{token}`.
 * - Halaman cek bisa dibuka tanpa login, jadi isinya sengaja minimal [OWNER 2026-11-30]: jenis dokumen, nomor, yayasan,
 *   lembaga, tanggal, jumlah, status (Sah/Batal) dan nama siswa **disamarkan** ("Ahm** Fau**"). Tanpa NIS, kelas,
 *   rincian tagihan, catatan, alasan batal, petugas, atau saldo tabungan.
 *
 * @phpstan-type VerifiedDocument array{type: string, number: string, tenant: string, organization: string, date: string, amount: int, student: string, status: string}
 */
final class DocumentVerification
{
    public const TOKEN_PATTERN = '[0-9a-f]{32}';

    public function __construct(
        private readonly EnrolledStudents $students,
    ) {}

    /**
     * Selalu dari APP_URL (bukan alamat yang sedang dipakai petugas, mis. IP jaringan lokal), agar QR yang tercetak
     * bisa dibuka orang tua dari mana saja.
     */
    public function url(string $token): string
    {
        return rtrim((string) config('app.url'), '/').'/cek/'.$token;
    }

    /**
     * Gambar QR (SVG) tautan cek, sebagai data URI untuk <img> — tanpa skrip/HTML mentah di halaman.
     */
    public function qrDataUri(string $token): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(160, 0), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($this->url($token)));
    }

    /**
     * Dokumen milik kode itu, lintas yayasan (pemindai tidak login). Null bila tidak ada.
     *
     * @return VerifiedDocument|null
     */
    public function find(string $token): ?array
    {
        if (preg_match('/^'.self::TOKEN_PATTERN.'$/', $token) !== 1) {
            return null;
        }

        $payment = DB::table('fn_payments as p')
            ->join('organizations as o', 'o.id', '=', 'p.organization_id')
            ->join('tenants as t', 't.id', '=', 'p.tenant_id')
            ->where('p.verify_token', $token)
            ->first(['p.tenant_id', 'p.enrollment_id', 'p.receipt_number as number', 'p.paid_on as date', 'p.amount', 'p.status', 'o.name as organization', 't.name as tenant']);

        if ($payment !== null) {
            return $this->document('Kuitansi pembayaran', $payment);
        }

        $entry = DB::table('fn_savings_entries as e')
            ->join('organizations as o', 'o.id', '=', 'e.organization_id')
            ->join('tenants as t', 't.id', '=', 'e.tenant_id')
            ->where('e.verify_token', $token)
            ->first(['e.tenant_id', 'e.enrollment_id', 'e.kind', 'e.slip_number as number', 'e.entry_date as date', 'e.amount', 'e.status', 'o.name as organization', 't.name as tenant']);

        if ($entry === null) {
            return null;
        }

        $label = match (SavingsEntryKind::from((string) $entry->kind)) {
            SavingsEntryKind::Deposit => 'Slip setoran tabungan',
            SavingsEntryKind::Withdrawal => 'Slip penarikan tabungan',
            SavingsEntryKind::InvoicePayment => 'Slip bayar tagihan dari tabungan',
        };

        return $this->document($label, $entry);
    }

    /**
     * "Ahmad Fauzi" → "Ahm** Fau**"; kata ≤ 3 huruf → huruf pertama saja ("Ali" → "A**").
     */
    public static function maskName(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(function (string $word): string {
            $length = mb_strlen($word);
            $kept = $length <= 3 ? 1 : 3;

            return mb_substr($word, 0, $kept).str_repeat('*', max(1, $length - $kept));
        }, $words));
    }

    /**
     * @return VerifiedDocument
     */
    private function document(string $type, stdClass $row): array
    {
        $enrollmentId = (string) $row->enrollment_id;
        $student = $this->students->describe((string) $row->tenant_id, [$enrollmentId])[$enrollmentId] ?? null;

        return [
            'type' => $type,
            'number' => (string) $row->number,
            'tenant' => (string) $row->tenant,
            'organization' => (string) $row->organization,
            'date' => substr((string) $row->date, 0, 10),
            'amount' => (int) $row->amount,
            'student' => $student === null ? '-' : self::maskName($student['name']),
            'status' => (string) $row->status,
        ];
    }
}
