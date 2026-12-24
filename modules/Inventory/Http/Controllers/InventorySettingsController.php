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
use Modules\Inventory\Application\Writeoff\WriteoffApprovalLimitSetting;
use Modules\Inventory\Http\Controllers\Concerns\HandlesInventoryActions;

/**
 * Pengaturan → Sarpras (PRD-013 §11.2 butir 7, IV-7b): batas persetujuan penghapusan berjenjang (se-Yayasan / per
 * jenjang / per lembaga, bisa dikunci; pola KS-5). Pemegang `inventory.categories.manage` tingkat Yayasan.
 */
final class InventorySettingsController
{
    use HandlesInventoryActions;

    public function __construct(
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(ScopedSettingOverview $settings): Response
    {
        $this->authorizeSettings();
        $label = fn (mixed $value): string => WriteoffApprovalLimitSetting::label(WriteoffApprovalLimitSetting::normalize($value));

        return Inertia::render('inventory/settings', [
            'writeoffLimit' => [
                'rules' => $settings->rules($this->tenantId(), WriteoffApprovalLimitSetting::KEY, $label),
                'usage' => $settings->usage($this->tenantId(), WriteoffApprovalLimitSetting::KEY, $label),
            ],
            'targets' => $settings->targetOptions($this->tenantId()),
            'defaultLimit' => WriteoffApprovalLimitSetting::DEFAULT,
        ]);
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
