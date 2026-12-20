<?php

namespace Modules\Inventory\Application\Stock;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Contracts\ActiveEmployees;
use Modules\HR\Contracts\EmployeeLookup;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stock\RequestStatus;
use Modules\Inventory\Domain\Stock\StockIssue;
use Modules\Inventory\Domain\Stock\Supply;
use Modules\Inventory\Domain\Stock\SupplyRequest;

/**
 * Permintaan barang habis pakai (PRD-013 §8.5, OD-IV-23): pegawai aktif mengajukan ke lembaga tempat ia ditempatkan,
 * langsung ke petugas (tanpa persetujuan atasan). Petugas menyerahkan sekali (jumlah ≤ diminta & ≤ saldo, boleh 0
 * per baris, minimal satu > 0) → menjadi barang keluar; atau menolak dengan alasan. Pengaju bisa membatalkan selama
 * masih Diajukan. Hak petugas (`inventory.items.manage` di lembaga permintaan) diperiksa controller.
 */
final class SupplyRequests
{
    public const MAX_LINES = 30;

    public const MAX_QUANTITY = 100_000;

    public function __construct(
        private readonly EmployeeLookup $lookup,
        private readonly ActiveEmployees $employees,
        private readonly IssueStock $issues,
        private readonly AuditLogger $audit,
        private readonly InventoryEmails $emails,
    ) {}

    /**
     * Lembaga tempat pegawai pemilik akun ini aktif ditempatkan (kosong = bukan pegawai aktif).
     *
     * @return list<string>
     */
    public function organizationsOf(string $tenantId, string $membershipId): array
    {
        $employeeId = $this->lookup->employeeIdForMembership($tenantId, $membershipId);

        if ($employeeId === null) {
            return [];
        }

        return $this->employees->describe($tenantId, [$employeeId])[$employeeId]['active_organization_ids'] ?? [];
    }

    /**
     * @param  array<mixed>  $lines  [['supply_id' => …, 'quantity' => …], …]
     *
     * @throws InventoryException
     */
    public function submit(string $tenantId, string $membershipId, mixed $organizationId, array $lines, mixed $note): SupplyRequest
    {
        $organizations = $this->organizationsOf($tenantId, $membershipId);

        if (! is_string($organizationId) || ! in_array($organizationId, $organizations, true)) {
            throw InventoryException::make('organization_id', 'Pilih lembaga tempat Anda ditempatkan.');
        }

        $noteText = is_string($note) ? trim((string) preg_replace('/\s+/u', ' ', $note)) : '';

        if (mb_strlen($noteText) > 300) {
            throw InventoryException::make('note', 'Catatan paling panjang 300 karakter.');
        }

        $parsed = $this->lines($tenantId, $lines);

        return DB::transaction(function () use ($tenantId, $membershipId, $organizationId, $parsed, $noteText): SupplyRequest {
            $request = new SupplyRequest;
            $request->fill([
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'requester_id' => $membershipId,
                'status' => RequestStatus::Submitted,
                'note' => $noteText === '' ? null : $noteText,
            ]);
            $request->save();

            foreach ($parsed as $line) {
                DB::table('inv_supply_request_lines')->insert([
                    'id' => (string) Str::uuid7(),
                    'request_id' => $request->id,
                    'supply_id' => $line['supply']->id,
                    'quantity' => $line['quantity'],
                ]);
            }

            $this->record(InventoryAuditAction::REQUEST_SUBMITTED, $request, ['baris' => count($parsed)]);
            $this->emails->requestSubmitted($request->id);

            return $request;
        });
    }

    /**
     * @throws InventoryException
     */
    public function cancel(SupplyRequest $request, string $membershipId): SupplyRequest
    {
        return DB::transaction(function () use ($request, $membershipId): SupplyRequest {
            $target = $this->lock($request);

            if ($target->requester_id !== $membershipId) {
                throw InventoryException::make('form', 'Hanya pengaju yang bisa membatalkan permintaan ini.');
            }

            $this->assertSubmitted($target, 'dibatalkan');
            $target->forceFill(['status' => RequestStatus::Cancelled])->save();
            $this->record(InventoryAuditAction::REQUEST_CANCELLED, $target, []);

            return $target;
        });
    }

    /**
     * @throws InventoryException
     */
    public function reject(SupplyRequest $request, mixed $reason, string $actorId): SupplyRequest
    {
        $text = is_string($reason) ? trim((string) preg_replace('/\s+/u', ' ', $reason)) : '';

        if (mb_strlen($text) < 5 || mb_strlen($text) > 300) {
            throw InventoryException::make('reason', 'Tulis alasan penolakan 5–300 karakter.');
        }

        return DB::transaction(function () use ($request, $text, $actorId): SupplyRequest {
            $target = $this->lock($request);
            $this->assertSubmitted($target, 'ditolak');
            $target->forceFill(['status' => RequestStatus::Rejected, 'reject_reason' => $text, 'decided_by' => $actorId, 'decided_at' => now()])->save();
            $this->record(InventoryAuditAction::REQUEST_REJECTED, $target, []);
            $this->emails->requestDecided($target->id, $actorId);

            return $target;
        });
    }

    /**
     * Serahkan sekali: jumlah per baris permintaan (kunci = id baris), dari satu gudang.
     *
     * @param  array<mixed>  $given  ['<id baris>' => jumlah, …]
     *
     * @throws InventoryException
     */
    public function fulfill(SupplyRequest $request, mixed $locationId, array $given, string $actorId): StockIssue
    {
        return DB::transaction(function () use ($request, $locationId, $given, $actorId): StockIssue {
            $target = $this->lock($request);
            $this->assertSubmitted($target, 'diserahkan');

            $lines = DB::table('inv_supply_request_lines')->where('request_id', $target->id)->orderBy('id')->get(['id', 'supply_id', 'quantity']);
            $issueLines = [];
            $amounts = [];

            foreach ($lines as $index => $line) {
                $raw = $given[$line->id] ?? '0';
                $text = is_int($raw) ? (string) $raw : (is_string($raw) ? trim($raw) : '');
                $text = $text === '' ? '0' : $text;

                if (preg_match('/^\d{1,7}$/', $text) !== 1) {
                    throw InventoryException::make("given.{$line->id}", 'Isi angka bulat 0 atau lebih.');
                }

                $amount = (int) $text;

                if ($amount > (int) $line->quantity) {
                    throw InventoryException::make("given.{$line->id}", "Melebihi yang diminta ({$line->quantity}).");
                }

                $amounts[(string) $line->id] = $amount;

                if ($amount > 0) {
                    $issueLines[] = ['supply_id' => (string) $line->supply_id, 'quantity' => (string) $amount, 'line_id' => (string) $line->id];
                }
            }

            if ($issueLines === []) {
                throw InventoryException::make('given', 'Isi minimal satu jumlah lebih dari 0. Bila tidak ada yang bisa diberikan, tolak permintaannya.');
            }

            try {
                $issue = $this->issues->handle(
                    $target->tenant_id,
                    $target->organization_id,
                    $locationId,
                    BusinessClock::todayString(),
                    $target->requester_id,
                    null,
                    // Keperluan = catatan pengaju bila ada (dipotong ke batas 200).
                    $target->note === null ? 'Permintaan barang' : mb_substr('Permintaan barang: '.$target->note, 0, 200),
                    array_map(fn (array $line): array => ['supply_id' => $line['supply_id'], 'quantity' => $line['quantity']], $issueLines),
                    $actorId,
                    $target->id,
                );
            } catch (InventoryException $exception) {
                // Galat baris dari IssueStock (lines.N.quantity) dipetakan ke isian baris permintaan.
                if (preg_match('/^lines\.(\d+)\.(quantity|supply_id)$/', $exception->field, $match) === 1 && isset($issueLines[(int) $match[1]])) {
                    throw InventoryException::make('given.'.$issueLines[(int) $match[1]]['line_id'], $exception->getMessage());
                }

                throw $exception;
            }

            foreach ($amounts as $lineId => $amount) {
                DB::table('inv_supply_request_lines')->where('id', $lineId)->update(['quantity_given' => $amount]);
            }

            $target->forceFill(['status' => RequestStatus::Fulfilled, 'decided_by' => $actorId, 'decided_at' => now()])->save();
            $this->record(InventoryAuditAction::REQUEST_FULFILLED, $target, ['baris_diberikan' => count($issueLines), 'baris' => $lines->count()]);
            $this->emails->requestDecided($target->id, $actorId);

            return $issue;
        });
    }

    private function lock(SupplyRequest $request): SupplyRequest
    {
        return SupplyRequest::query()->withoutGlobalScope('tenant')->whereKey($request->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws InventoryException
     */
    private function assertSubmitted(SupplyRequest $request, string $verb): void
    {
        if ($request->status !== RequestStatus::Submitted) {
            throw InventoryException::make('form', "Permintaan berstatus {$request->status->label()}; tidak bisa {$verb}.");
        }
    }

    /**
     * @param  array<mixed>  $lines
     * @return list<array{supply: Supply, quantity: int}>
     *
     * @throws InventoryException
     */
    private function lines(string $tenantId, array $lines): array
    {
        if ($lines === []) {
            throw InventoryException::make('lines', 'Tambahkan minimal satu barang.');
        }

        if (count($lines) > self::MAX_LINES) {
            throw InventoryException::make('lines', 'Paling banyak '.self::MAX_LINES.' barang per permintaan.');
        }

        $ids = [];

        foreach ($lines as $line) {
            if (is_array($line) && is_string($line['supply_id'] ?? null) && Str::isUuid($line['supply_id'])) {
                $ids[] = $line['supply_id'];
            }
        }

        $supplies = Supply::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereIn('id', $ids)->where('is_active', true)->get()->keyBy('id');
        $parsed = [];
        $seen = [];

        foreach (array_values($lines) as $index => $line) {
            $line = is_array($line) ? $line : [];
            $supply = $supplies->get(is_string($line['supply_id'] ?? null) ? $line['supply_id'] : '');

            if (! $supply instanceof Supply) {
                throw InventoryException::make("lines.{$index}.supply_id", 'Pilih barang dari katalog.');
            }

            if (isset($seen[$supply->id])) {
                throw InventoryException::make("lines.{$index}.supply_id", "{$supply->name} sudah ada di baris ".($seen[$supply->id] + 1).'.');
            }

            $seen[$supply->id] = $index;
            $raw = is_int($line['quantity'] ?? null) ? (string) $line['quantity'] : (is_string($line['quantity'] ?? null) ? trim($line['quantity']) : '');

            if (preg_match('/^\d{1,6}$/', $raw) !== 1 || (int) $raw < 1 || (int) $raw > self::MAX_QUANTITY) {
                throw InventoryException::make("lines.{$index}.quantity", 'Jumlah minimal 1.');
            }

            $parsed[] = ['supply' => $supply, 'quantity' => (int) $raw];
        }

        return $parsed;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(string $action, SupplyRequest $request, array $changes): void
    {
        $this->audit->record($action, InventoryAuditAction::SUBJECT_REQUEST, $request->id, $changes, organizationId: $request->organization_id, tenantId: $request->tenant_id);
    }
}
