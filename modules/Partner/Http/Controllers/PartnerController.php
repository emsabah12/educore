<?php

namespace Modules\Partner\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Modules\Partner\Application\Partner\ManagePartners;
use Modules\Partner\Application\Partner\PartnerDirectory;
use Modules\Partner\Application\Partner\PartnerInput;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\Partner\PartnerUnit;
use Modules\Partner\Domain\PartnerException;

/**
 * Halaman Mitra (PRD-015 §5, §9; MT-1a). Lihat: `partner.partners.view` (disaring per lembaga). Kelola: hanya dari
 * tingkat Yayasan (lembaga kerja Seluruh Yayasan), karena mitra berlaku lintas lembaga (OD-MT-09).
 */
final class PartnerController
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly PartnerDirectory $directory,
        private readonly ManagePartners $partners,
    ) {}

    public function index(): Response
    {
        Gate::authorize(PartnerAccess::VIEW);

        return Inertia::render('partner/index', [
            'partners' => $this->directory->list($this->tenantId()),
            'canManage' => $this->canManage(),
        ]);
    }

    public function show(string $partner): Response
    {
        Gate::authorize(PartnerAccess::VIEW);
        $target = $this->find($partner);
        $canManage = $this->canManage();

        return Inertia::render('partner/show', [
            'partner' => [
                'id' => $target->id,
                'name' => $target->name,
                'contact_name' => $target->contact_name,
                'phone' => $target->phone,
                'bank_name' => $target->bank_name,
                // Nomor lengkap hanya dikirim ke pengelola (dibutuhkan form Ubah); lainnya tersamar (§5 butir 3).
                'account_number' => $canManage ? $target->account_number : $target->maskedAccountNumber(),
                'account_holder' => $target->account_holder,
                'address' => $target->address,
                'email' => $target->email,
                'note' => $target->note,
                'is_active' => $target->is_active,
            ],
            'units' => $this->directory->unitsOf($target),
            'canManage' => $canManage,
            'kinds' => BusinessKind::options(),
            'organizations' => $canManage ? $this->directory->organizationOptions($this->tenantId()) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage();
        $partner = $this->attempt(fn (): Partner => $this->partners->create($this->tenantId(), PartnerInput::from($request->all())), 'create');
        $this->toast("Mitra {$partner->name} ditambahkan. Lanjutkan dengan menambah tempat usahanya.");

        return to_route('partner.partners.show', ['partner' => $partner->id]);
    }

    public function update(Request $request, string $partner): RedirectResponse
    {
        $this->authorizeManage();
        $target = $this->find($partner);
        $this->attempt(fn (): Partner => $this->partners->update($target, PartnerInput::from($request->all())), 'edit');

        return $this->done('Data mitra disimpan.');
    }

    public function deactivate(string $partner): RedirectResponse
    {
        $this->authorizeManage();
        $target = $this->partners->setActive($this->find($partner), false);

        return $this->done("Mitra {$target->name} dinonaktifkan.");
    }

    public function activate(string $partner): RedirectResponse
    {
        $this->authorizeManage();
        $target = $this->partners->setActive($this->find($partner), true);

        return $this->done("Mitra {$target->name} diaktifkan kembali.");
    }

    public function storeUnit(Request $request, string $partner): RedirectResponse
    {
        $this->authorizeManage();
        $target = $this->find($partner);
        $organizationId = $request->input('organization_id');
        $kind = $request->input('kind');

        $this->attempt(fn (): PartnerUnit => $this->partners->addUnit(
            $target,
            is_string($organizationId) && Str::isUuid($organizationId)
                ? $organizationId
                : throw PartnerException::make('organization_id', 'Pilih lembaga yang aktif.'),
            (is_string($kind) ? BusinessKind::tryFrom($kind) : null)
                ?? throw PartnerException::make('kind', 'Pilih jenis usaha.'),
        ), 'unit');

        return $this->done('Tempat usaha ditambahkan.');
    }

    public function deactivateUnit(string $partner, string $unit): RedirectResponse
    {
        return $this->switchUnit($partner, $unit, false, 'Tempat usaha dinonaktifkan.');
    }

    public function activateUnit(string $partner, string $unit): RedirectResponse
    {
        return $this->switchUnit($partner, $unit, true, 'Tempat usaha diaktifkan kembali.');
    }

    private function switchUnit(string $partner, string $unit, bool $active, string $message): RedirectResponse
    {
        $this->authorizeManage();
        $target = $this->find($partner);
        $row = PartnerUnit::query()->where('partner_id', $target->id)->whereKey($unit)->first() ?? abort(404);
        $this->attempt(fn (): PartnerUnit => $this->partners->setUnitActive($target, $row, $active), "unit-status-{$row->id}");

        return $this->done($message);
    }

    /** Mitra yang boleh dilihat pengguna; di luar cakupan atau yayasan lain → 404. */
    private function find(string $id): Partner
    {
        return $this->directory->find($this->tenantId(), $id) ?? abort(404);
    }

    private function canManage(): bool
    {
        return $this->authorization->inspectTarget(PartnerAccess::MANAGE, null, null)->allowed();
    }

    private function authorizeManage(): void
    {
        $this->authorization->inspectTarget(PartnerAccess::MANAGE, null, null)->authorize();
    }

    private function tenantId(): string
    {
        return app(TenantContext::class)->require()->tenantId;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action, string $errorBag): mixed
    {
        try {
            return $action();
        } catch (PartnerException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()])->errorBag($errorBag);
        }
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }

    private function done(string $message): RedirectResponse
    {
        $this->toast($message);

        return back();
    }
}
