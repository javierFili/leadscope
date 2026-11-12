<?php

namespace App\Modules\Reports\Providers;

use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Reports\Domain\Models\Report;
use Illuminate\Support\Facades\Route;

class ReportsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Reports';
    }

    protected function bootModule(): void
    {
        Route::bind('report', fn (string $v) => Report::where('uuid', $v)->firstOrFail());
    }
}
