<?php

namespace Modules\Laundry\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Application\Billing\LaundryTariffs;
use Modules\Laundry\Http\Controllers\Concerns\WorksWithLaundry;

/**
 * Laundry → Tarif laundry (PRD-014 §6.1, LD-2): tarif, fee pesantren, dan hak mitra per lembaga × tahun ajaran. Hanya
 * pemilik `laundry.fees.manage`, karena halaman ini memuat pembagian uang antara pesantren dan mitra.
 */
final class TariffController
{
    use WorksWithLaundry;

    public function index(Request $request, LaundryTariffs $tariffs): Response
    {
        Gate::authorize(LaundryAccess::FEES_MANAGE);
        $organizations = $this->organizations(LaundryAccess::FEES_MANAGE);
        $requested = $request->query('lembaga');
        $organizationId = is_string($requested) && in_array($requested, array_column($organizations, 'value'), true) ? $requested : ($organizations[0]['value'] ?? null);

        return Inertia::render('laundry/tariffs', [
            'organizations' => $organizations,
            'organizationId' => $organizationId,
            'rows' => $organizationId === null ? [] : $tariffs->rows($this->tenantId(), $organizationId),
        ]);
    }

    public function store(Request $request, LaundryTariffs $tariffs): RedirectResponse
    {
        $organizationId = $request->string('organization_id')->value();
        $yearId = $request->string('academic_year_id')->value();
        $this->authorizeAt($organizationId, LaundryAccess::FEES_MANAGE);
        $this->attempt(fn () => $tariffs->set(
            $this->tenantId(), $organizationId, Str::isUuid($yearId) ? $yearId : '', $request->input('tariff'), $request->input('fee'), $this->actorId(),
        ), 'tariff');

        return $this->done('Tarif laundry disimpan. Berlaku untuk tagihan yang dibuat sesudah ini.');
    }
}
