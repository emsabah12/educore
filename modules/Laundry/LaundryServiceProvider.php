<?php

namespace Modules\Laundry;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Academic\Contracts\Events\EnrollmentClosed;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Finance\Contracts\FeeAudiences;
use Modules\Laundry\Application\Audit\LaundryAuditAction;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Application\Billing\LaundryFeeAudience;
use Modules\Laundry\Application\Participant\ManageParticipants;
use Modules\Laundry\Console\PruneParticipantImportsCommand;
use Modules\Partner\Contracts\PartnerUnits;
use Modules\Partner\Contracts\PartnerUsages;

/**
 * Modul Laundry (PRD-014).
 *
 * Aturan dependency (PRD-014 §3): Laundry → Core + kontrak publik Academic, Finance, dan Partner. Tidak ada modul yang
 * bergantung pada Laundry. Di-boot paling akhir karena memperluas role Finance dan mengisi registri Partner.
 */
class LaundryServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function boot(): void
    {
        parent::boot();

        LaundryAccess::register($this->app->make(AccessCatalog::class));
        AuditAction::registerLabels(LaundryAuditAction::labels());

        // Pendaftaran santri ditutup → kepesertaannya ikut berakhir (PRD-014 §5 butir 4).
        Event::listen(EnrollmentClosed::class, [ManageParticipants::class, 'handleEnrollmentClosed']);

        // Mitra/tempat usaha yang masih punya peserta tidak bisa dinonaktifkan (PRD-015 §5 butir 1).
        $this->app->make(PartnerUsages::class)->register(PartnerUnits::LAUNDRY, 'peserta laundry', ManageParticipants::countCurrent(...));

        // Jenis biaya "Hanya peserta laundry" di Keuangan (PRD-014 §3, §6; LD-2).
        $this->app->make(FeeAudiences::class)->register(FeeAudiences::LAUNDRY, fn (): LaundryFeeAudience => $this->app->make(LaundryFeeAudience::class));

        if ($this->app->runningInConsole()) {
            $this->commands([PruneParticipantImportsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('laundry:prune-imports')->hourly()->withoutOverlapping();
        });
    }
}
