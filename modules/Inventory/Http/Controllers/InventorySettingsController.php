<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Settings\ScopedSettingOverview;
use Modules\Core\Application\Settings\SetScopedSetting;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Settings\Exceptions\SettingException;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\FundSource\ManageFundSources;
use Modules\Inventory\Application\Report\PrintProfiles;
use Modules\Inventory\Application\Writeoff\WriteoffApprovalLimitSetting;
use Modules\Inventory\Domain\Asset\FundSource;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Pengaturan → Sarpras (PRD-013 §11.2 butir 7, IV-7b): batas persetujuan penghapusan berjenjang (se-Yayasan / per
 * jenjang / per lembaga, bisa dikunci; pola KS-5), sumber dana aset (§21.2) dan identitas cetak KIR format pemerintah per
 * lembaga (§21.3). Pemegang `inventory.categories.manage` tingkat Yayasan.
 */
final class InventorySettingsController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(Request $request, ScopedSettingOverview $settings, ManageFundSources $fundSources, PrintProfiles $profiles): Response
    {
        $this->authorizeSettings();
        $targets = $settings->targetOptions($this->tenantId());
        $requested = $request->query('lembaga');
        $profileOrganization = is_string($requested) && in_array($requested, array_column($targets['organizations'], 'value'), true)
            ? $requested
            : ($targets['organizations'][0]['value'] ?? null);
        $label = fn (mixed $value): string => WriteoffApprovalLimitSetting::label(WriteoffApprovalLimitSetting::normalize($value));

        return Inertia::render('inventory/settings', [
            'writeoffLimit' => [
                'rules' => $settings->rules($this->tenantId(), WriteoffApprovalLimitSetting::KEY, $label),
                'usage' => $settings->usage($this->tenantId(), WriteoffApprovalLimitSetting::KEY, $label),
            ],
            'targets' => $targets,
            'defaultLimit' => WriteoffApprovalLimitSetting::DEFAULT,
            'fundSources' => $fundSources->list($this->tenantId()),
            'printProfile' => $profileOrganization === null ? null : [
                'organization_id' => $profileOrganization,
                'own' => $profiles->own($this->tenantId(), $profileOrganization),
                'effective' => $profiles->effective($this->tenantId(), $profileOrganization),
                'max_lines' => PrintProfiles::MAX_HEADER_LINES,
            ],
        ]);
    }

    public function storeFundSource(Request $request, ManageFundSources $fundSources): RedirectResponse
    {
        $this->authorizeSettings();

        try {
            $source = $fundSources->create($this->tenantId(), $request->input('code'), $request->input('name'));
        } catch (InventoryException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()])->errorBag('fundSource');
        }

        return $this->done("Sumber dana {$source->name} ditambahkan.");
    }

    public function updateFundSource(Request $request, string $fundSource, ManageFundSources $fundSources): RedirectResponse
    {
        $this->authorizeSettings();
        $source = $this->fundSource($fundSource);

        try {
            $fundSources->update($source, $request->input('code'), $request->input('name'));
        } catch (InventoryException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()])->errorBag('fundSource');
        }

        return $this->done("Sumber dana {$source->name} disimpan.");
    }

    public function toggleFundSource(string $fundSource, ManageFundSources $fundSources): RedirectResponse
    {
        $this->authorizeSettings();
        $source = $fundSources->setActive($this->fundSource($fundSource), ! $this->fundSource($fundSource)->is_active);

        return $this->done($source->is_active ? "Sumber dana {$source->name} diaktifkan." : "Sumber dana {$source->name} dinonaktifkan.");
    }

    public function destroyFundSource(string $fundSource, ManageFundSources $fundSources): RedirectResponse
    {
        $this->authorizeSettings();
        $source = $this->fundSource($fundSource);

        try {
            $fundSources->delete($source);
        } catch (InventoryException $exception) {
            throw ValidationException::withMessages(['fund_source' => $exception->getMessage()]);
        }

        return $this->done("Sumber dana {$source->name} dihapus.");
    }

    public function fillFundSources(ManageFundSources $fundSources): RedirectResponse
    {
        $this->authorizeSettings();
        $added = $fundSources->fillDefaults($this->tenantId());

        return $this->done($added === 0 ? 'Semua sumber dana contoh sudah ada.' : "{$added} sumber dana contoh ditambahkan.");
    }

    public function savePrintProfile(Request $request, ScopedSettingOverview $settings, PrintProfiles $profiles): RedirectResponse
    {
        $this->authorizeSettings();
        $organizationId = $request->input('organization_id');

        if (! is_string($organizationId) || ! in_array($organizationId, array_column($settings->targetOptions($this->tenantId())['organizations'], 'value'), true)) {
            abort(404);
        }

        try {
            $profiles->save($this->tenantId(), $organizationId, $request->all());
        } catch (InventoryException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()])->errorBag('printProfile');
        }

        return $this->done('Identitas cetak disimpan.');
    }

    private function fundSource(string $id): FundSource
    {
        return FundSource::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenantId())->whereKey($id)->firstOrFail();
    }

    public function setWriteoffLimit(Request $request, SetScopedSetting $settings): RedirectResponse
    {
        $this->authorizeSettings();

        $request->validateWithBag('writeoffLimit', [
            'target' => ['required', Rule::in(['yayasan', 'jenjang', 'lembaga'])],
            'jenjang' => ['nullable', 'required_if:target,jenjang', Rule::enum(Jenjang::class)],
            'organization_id' => ['nullable', 'required_if:target,lembaga', 'uuid'],
            'enforced' => ['nullable', 'boolean'],
        ], [
            'jenjang.required_if' => 'Pilih jenjang.',
            'organization_id.required_if' => 'Pilih lembaga atau unit.',
        ]);

        $text = str_replace(['.', ' ', 'Rp', 'rp'], '', trim((string) $request->input('limit')));
        $limit = filter_var($text, FILTER_VALIDATE_INT);

        if ($limit === false || $limit < 0 || $limit > WriteoffApprovalLimitSetting::MAX) {
            throw ValidationException::withMessages(['limit' => 'Isi batas dalam rupiah tanpa desimal (0 = tanpa batas).'])->errorBag('writeoffLimit');
        }

        [$organizationId, $jenjang] = match ($request->string('target')->value()) {
            'jenjang' => [null, Jenjang::from($request->string('jenjang')->value())],
            'lembaga' => [$request->string('organization_id')->value(), null],
            default => [null, null],
        };

        try {
            $settings->handle(WriteoffApprovalLimitSetting::KEY, $organizationId, $jenjang, $limit, $request->boolean('enforced'));
        } catch (SettingException $exception) {
            throw ValidationException::withMessages(['limit' => $exception->getMessage()])->errorBag('writeoffLimit');
        }

        return $this->done('Batas persetujuan penghapusan disimpan. Berlaku untuk keputusan berikutnya.');
    }

    /** Hanya pemegang izin kelola kategori pada tingkat Yayasan (pola halaman Kategori barang). */
    private function authorizeSettings(): void
    {
        if (! $this->authorization->inspectTarget(InventoryAccess::CATEGORIES_MANAGE, null, null)->allowed()) {
            abort(403);
        }
    }
}
