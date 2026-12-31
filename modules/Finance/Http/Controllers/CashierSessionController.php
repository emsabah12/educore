<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Cash\ExpenseFileStore;
use Modules\Finance\Application\Cash\ManageCashAccounts;
use Modules\Finance\Application\Cash\ManageExpenses;
use Modules\Finance\Application\Cashier\CashierDrawer;
use Modules\Finance\Application\Cashier\CashierSessionReportExport;
use Modules\Finance\Application\Cashier\CashierSessions;
use Modules\Finance\Application\Cashier\CashierSessionSetting;
use Modules\Finance\Application\Cashier\ManageCashierSessions;
use Modules\Finance\Application\Cashier\VerifyCashierSessions;
use Modules\Finance\Domain\Cashier\CashierSessionStatus;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sesi kasir (PRD-017): buka, isi berjalan, bayar pengajuan yang disetujui, hitung, tutup (TK-1); periksa, kembalikan,
 * dan laporan harian (TK-2).
 *
 * - Buka & bayar: `finance.cashier.operate` di lembaga itu. Aksi hanya pada sesi milik sendiri.
 * - Lihat & periksa sesi kasir lain: `finance.cashier.verify` di lembaganya. Selain itu → 404.
 *
 * @phpstan-import-type SessionDetail from CashierSessions
 */
final class CashierSessionController
{
    use WorksPerOrganization;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
        private readonly CashierSessions $sessions,
        private readonly ManageCashierSessions $manage,
    ) {}

    public function index(Request $request, CashierDrawer $drawer, CashierSessionSetting $setting): Response
    {
        $desks = [];
        $verifyIds = [];

        foreach ($this->organizations() as $organization) {
            if ($this->authorization->allows(FinanceAccess::CASHIER_VERIFY, $organization['value'])) {
                $verifyIds[] = $organization['value'];
            }

            if ($this->authorization->allows(FinanceAccess::CASHIER_OPERATE, $organization['value'])) {
                $current = $drawer->current($organization['value'], $this->membershipId());
                $desks[] = $organization + ['required' => $setting->required($this->tenantId(), $organization['value']), 'session_id' => $current === null ? null : (string) $current->id];
            }
        }

        if ($desks === [] && $verifyIds === []) {
            abort(403);
        }

        $cashiers = $verifyIds === [] ? [] : $this->sessions->cashiers($this->tenantId(), $this->membershipId(), $verifyIds);
        $filters = $verifyIds === [] ? ['date' => null, 'cashier' => null, 'status' => null] : $this->filters($request, array_column($cashiers, 'value'));

        return Inertia::render('finance/cashier-sessions', [
            'filters' => $filters,
            'options' => ['cashiers' => $cashiers, 'statuses' => self::statusOptions()],
            'returned' => $this->sessions->returned($this->tenantId(), $this->membershipId()),
            'desks' => $desks,
            'canVerify' => $verifyIds !== [],
            // Dari halaman Kasir: buka form untuk lembaga yang sedang dilayani.
            'openFor' => in_array($request->query('buka'), array_column(array_filter($desks, fn (array $desk): bool => $desk['session_id'] === null), 'value'), true) ? $request->query('buka') : null,
            'sessions' => $this->sessions->list($this->tenantId(), $this->membershipId(), $verifyIds, max(1, $request->integer('halaman', 1)), $filters),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['organization_id' => ['required', 'uuid'], 'opening_amount' => ['required', 'string', 'max:30']], [
            'organization_id.required' => 'Pilih lembaga.', 'opening_amount.required' => 'Isi saldo awal; tulis 0 bila laci kosong.',
        ]);
        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::CASHIER_OPERATE);
        $id = $this->attempt(fn (): string => $this->manage->open($this->tenantId(), $organizationId, $this->membershipId(), $request->input('opening_amount')));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sesi kasir dibuka.']);

        return redirect()->route('finance.cashier-sessions.show', ['session' => $id]);
    }

    public function show(string $session): Response
    {
        $row = $this->readable($session);
        $own = $row['cashier_membership_id'] === $this->membershipId();
        $canPay = $own && $row['status'] === CashierSessionStatus::Open->value && ! $row['stale'] && $this->authorization->allows(FinanceAccess::CASHIER_OPERATE, $row['organization_id']);
        unset($row['cashier_membership_id']);

        return Inertia::render('finance/cashier-session', [
            'cashierSession' => $row,
            'moves' => $this->sessions->moves($this->tenantId(), $session),
            'own' => $own,
            'canVerify' => ! $own && $row['status'] === CashierSessionStatus::Closed->value,
            'payable' => $canPay ? $this->sessions->payable($this->tenantId(), $row['organization_id'], $this->membershipId()) : null,
            'denominations' => ManageCashierSessions::DENOMINATIONS,
            'limits' => ['note' => ManageCashierSessions::NOTE_MAX, 'fileKb' => ExpenseFileStore::MAX_KILOBYTES],
        ]);
    }

    public function count(Request $request, string $session): RedirectResponse
    {
        $this->own($session);
        $request->validate(['counts' => ['required', 'array']], ['counts.required' => 'Isi jumlah uang per pecahan.']);
        $matches = $this->attempt(fn (): bool => $this->manage->count($session, (array) $request->input('counts')));

        return $this->done($matches ? 'Uangnya cocok. Sesi kasir ditutup.' : 'Hitungan disimpan. Ada selisih; isi alasannya untuk menutup sesi.');
    }

    public function close(Request $request, string $session): RedirectResponse
    {
        $this->own($session);
        $this->attempt(function () use ($request, $session): bool {
            $this->manage->close($session, $request->string('note')->value());

            return true;
        });

        return $this->done('Sesi kasir ditutup.');
    }

    public function resume(string $session): RedirectResponse
    {
        $this->own($session);
        $this->attempt(function () use ($session): bool {
            $this->manage->resume($session);

            return true;
        });

        return $this->done('Sesi dilanjutkan. Hitung uangnya lagi saat menutup.');
    }

    /** Bayar tunai pengajuan yang sudah disetujui, dari laci sesi ini. */
    public function pay(Request $request, string $session, string $expense, ManageExpenses $expenses, ManageCashAccounts $accounts): RedirectResponse
    {
        $row = $this->own($session);
        $this->authorizeAt($row['organization_id'], FinanceAccess::CASHIER_OPERATE);
        $owner = $expenses->ownerOf($this->tenantId(), $expense);

        if ($owner === false || $owner['organization_id'] !== $row['organization_id']) {
            abort(404);
        }

        $megabytes = ExpenseFileStore::MAX_KILOBYTES / 1024;
        $request->validate(['proof' => ['nullable', 'file', 'max:'.ExpenseFileStore::MAX_KILOBYTES, 'mimes:pdf,jpg,jpeg,png']], [
            'proof.max' => "Ukuran file maksimal {$megabytes} MB.", 'proof.mimes' => 'File harus berupa PDF, JPG, atau PNG.', 'proof.uploaded' => "File gagal diunggah. Pastikan ukurannya maksimal {$megabytes} MB.",
        ]);

        $this->attempt(function () use ($request, $row, $expense, $expenses, $accounts): bool {
            $expenses->realize($this->tenantId(), $expense, $accounts->cashAccountId($this->tenantId(), $row['organization_id']), BusinessClock::todayString(), $request->input('amount'), $request->file('proof'), $this->membershipId(), fromDrawer: true);

            return true;
        });

        return $this->done('Pembayaran tunai dicatat di sesi ini.');
    }

    /** Hitung ulang sesi yang dikembalikan bendahara. */
    public function recount(Request $request, string $session): RedirectResponse
    {
        $this->own($session);
        $request->validate(['counts' => ['required', 'array']], ['counts.required' => 'Isi jumlah uang per pecahan.']);
        $this->attempt(function () use ($request, $session): bool {
            $this->manage->recount($session, (array) $request->input('counts'), $request->string('note')->value());

            return true;
        });

        return $this->done('Hitungan ulang dikirim ke bendahara.');
    }

    public function verify(Request $request, string $session, VerifyCashierSessions $verifier): RedirectResponse
    {
        $this->verifiable($session);
        $difference = $this->attempt(fn (): int => $verifier->verify($session, $this->membershipId(), $request->input('amount'), $request->string('note')->value()));

        return $this->done($difference === 0 ? 'Sesi kasir diperiksa. Uangnya cocok.' : 'Sesi kasir diperiksa. Selisihnya dicatat di buku kas.');
    }

    public function giveBack(Request $request, string $session, VerifyCashierSessions $verifier): RedirectResponse
    {
        $this->verifiable($session);
        $this->attempt(function () use ($request, $session, $verifier): bool {
            $verifier->giveBack($session, $this->membershipId(), $request->string('note')->value());

            return true;
        });

        return $this->done('Sesi dikembalikan ke kasir untuk dihitung ulang.');
    }

    /** Laporan harian kasir, siap cetak (§9). */
    public function report(string $session): Response
    {
        $row = $this->reportable($session);
        unset($row['cashier_membership_id']);

        return Inertia::render('print/cashier-session', [
            'tenant' => $this->tenantName(),
            'cashierSession' => $row,
            'moves' => $this->sessions->moves($this->tenantId(), $session),
        ]);
    }

    public function export(string $session, CashierSessionReportExport $export): BinaryFileResponse
    {
        $row = $this->reportable($session);
        $path = tempnam(sys_get_temp_dir(), 'educore-kasir-');

        if ($path === false) {
            abort(500, 'File laporan tidak bisa dibuat.');
        }

        $export->write($row, $this->sessions->moves($this->tenantId(), $session), $this->tenantName(), $path);
        $name = trim(strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', "{$row['organization']}-{$row['cashier']}")), '-');

        return response()->download($path, "laporan-kasir-{$name}-{$row['date']}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /**
     * Sesi sendiri, atau sesi di lembaga yang boleh diperiksa; selain itu 404.
     *
     * @return SessionDetail
     */
    private function readable(string $session): array
    {
        $row = $this->sessions->find($this->tenantId(), $session) ?? abort(404);

        if ($row['cashier_membership_id'] !== $this->membershipId() && ! $this->authorization->allows(FinanceAccess::CASHIER_VERIFY, $row['organization_id'])) {
            abort(404);
        }

        return $row;
    }

    private function verifiable(string $session): void
    {
        if (! $this->authorization->allows(FinanceAccess::CASHIER_VERIFY, $this->readable($session)['organization_id'])) {
            abort(403);
        }
    }

    /**
     * Laporan baru ada sesudah kasir menutup sesinya, supaya angka sistem tidak terbaca sebelum uangnya dihitung (§4).
     *
     * @return SessionDetail
     */
    private function reportable(string $session): array
    {
        $row = $this->readable($session);

        if (CashierSessionStatus::from($row['status'])->running()) {
            abort(404);
        }

        return $row;
    }

    private function tenantName(): string
    {
        return (string) Tenant::query()->whereKey($this->tenantId())->value('name');
    }

    /**
     * @param  list<string>  $cashiers
     * @return array{date: string|null, cashier: string|null, status: string|null}
     */
    private function filters(Request $request, array $cashiers): array
    {
        $date = $request->query('tanggal');
        $cashier = $request->query('kasir');
        $status = $request->query('status');

        return [
            'date' => is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $date : null,
            'cashier' => is_string($cashier) && in_array($cashier, $cashiers, true) ? $cashier : null,
            'status' => is_string($status) && in_array($status, array_column(self::statusOptions(), 'value'), true) ? $status : null,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function statusOptions(): array
    {
        return [
            ['value' => CashierSessions::FILTER_PENDING, 'label' => 'Perlu ditindaklanjuti'],
            ...array_map(fn (CashierSessionStatus $status): array => ['value' => $status->value, 'label' => $status->label()], CashierSessionStatus::cases()),
        ];
    }

    /**
     * Sesi milik pengguna ini; milik orang lain → 404 walau ia pemeriksa.
     *
     * @return SessionDetail
     */
    private function own(string $session): array
    {
        $row = $this->sessions->find($this->tenantId(), $session);

        if ($row === null || $row['cashier_membership_id'] !== $this->membershipId()) {
            abort(404);
        }

        return $row;
    }

    private function membershipId(): string
    {
        return $this->tenantContext->require()->membershipId;
    }
}
