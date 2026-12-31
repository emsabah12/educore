<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Cash\ExpenseFileStore;
use Modules\Finance\Application\Cash\ManageCashAccounts;
use Modules\Finance\Application\Cash\ManageExpenses;
use Modules\Finance\Application\Cashier\CashierDrawer;
use Modules\Finance\Application\Cashier\CashierSessions;
use Modules\Finance\Application\Cashier\CashierSessionSetting;
use Modules\Finance\Application\Cashier\ManageCashierSessions;
use Modules\Finance\Domain\Cashier\CashierSessionStatus;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;

/**
 * Sesi kasir (PRD-017, TK-1): buka, isi berjalan, bayar pengajuan yang disetujui, hitung, tutup.
 *
 * - Buka & bayar: `finance.cashier.operate` di lembaga itu. Aksi hanya pada sesi milik sendiri.
 * - Lihat sesi kasir lain: `finance.cashier.verify` di lembaganya. Selain itu → 404.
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

        return Inertia::render('finance/cashier-sessions', [
            'desks' => $desks,
            'canVerify' => $verifyIds !== [],
            // Dari halaman Kasir: buka form untuk lembaga yang sedang dilayani.
            'openFor' => in_array($request->query('buka'), array_column(array_filter($desks, fn (array $desk): bool => $desk['session_id'] === null), 'value'), true) ? $request->query('buka') : null,
            'sessions' => $this->sessions->list($this->tenantId(), $this->membershipId(), $verifyIds, max(1, $request->integer('halaman', 1))),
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
        $row = $this->sessions->find($this->tenantId(), $session) ?? abort(404);
        $own = $row['cashier_membership_id'] === $this->membershipId();

        if (! $own && ! $this->authorization->allows(FinanceAccess::CASHIER_VERIFY, $row['organization_id'])) {
            abort(404);
        }

        $canPay = $own && $row['status'] === CashierSessionStatus::Open->value && ! $row['stale'] && $this->authorization->allows(FinanceAccess::CASHIER_OPERATE, $row['organization_id']);
        unset($row['cashier_membership_id']);

        return Inertia::render('finance/cashier-session', [
            'cashierSession' => $row,
            'moves' => $this->sessions->moves($this->tenantId(), $session),
            'own' => $own,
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
