<?php

use App\Modules\Reports\Presentation\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
Route::get('reports/{report}', [ReportController::class, 'show'])->name('reports.show');
Route::get('companies/{company}/reports', [ReportController::class, 'forCompany'])->name('companies.reports');
Route::post('companies/{company}/reports', [ReportController::class, 'store'])->middleware('throttle:expensive-actions')->name('companies.reports.store');
