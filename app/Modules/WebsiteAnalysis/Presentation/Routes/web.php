<?php

use App\Modules\WebsiteAnalysis\Presentation\Http\Controllers\WebsiteAnalysisController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/website-analyses', [WebsiteAnalysisController::class, 'page'])->name('website-analyses.index');
    Route::get('/website-analyses/compare/{before}/{after}', [WebsiteAnalysisController::class, 'comparePage'])->name('website-analyses.compare');
});
