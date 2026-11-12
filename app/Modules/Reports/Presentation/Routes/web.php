<?php

use App\Modules\Reports\Presentation\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/reports', [ReportController::class, 'page'])->name('reports.index');
    Route::get('/reports/{report}/download', [ReportController::class, 'download'])->name('reports.download');
});
