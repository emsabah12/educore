<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use Modules\Academic\AcademicServiceProvider;
use Modules\Core\CoreServiceProvider;
use Modules\Dormitory\DormitoryServiceProvider;
use Modules\Finance\FinanceServiceProvider;
use Modules\HR\HRServiceProvider;
use Modules\Inventory\InventoryServiceProvider;
use Modules\Laundry\LaundryServiceProvider;
use Modules\Partner\PartnerServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,

    // Modul EduCore — urutan mengikuti arah dependency (ADR-001 §2.2):
    // Core → HR → Academic → Finance → Dormitory → Inventory → Partner → Laundry
    CoreServiceProvider::class,
    HRServiceProvider::class,
    AcademicServiceProvider::class,
    FinanceServiceProvider::class,
    DormitoryServiceProvider::class,
    InventoryServiceProvider::class,
    PartnerServiceProvider::class,
    LaundryServiceProvider::class,
];
