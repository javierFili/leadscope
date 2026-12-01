<?php

use App\Modules\WebsiteAnalysis\Presentation\Http\Controllers\PeopleDiscoveryController;
use App\Modules\WebsiteAnalysis\Presentation\Http\Controllers\WebsiteAnalysisController;
use Illuminate\Support\Facades\Route;

Route::get('website-analyses', [WebsiteAnalysisController::class, 'index'])->name('website-analyses.index');
Route::get('website-analyses/{analysis}', [WebsiteAnalysisController::class, 'show'])->name('website-analyses.show');
Route::get('website-analyses/{before}/compare/{after}', [WebsiteAnalysisController::class, 'compare'])->name('website-analyses.compare');
Route::patch('website-findings/{finding}/review', [WebsiteAnalysisController::class, 'reviewFinding'])->name('website-findings.review');
Route::get('companies/{company}/website-analyses', [WebsiteAnalysisController::class, 'forCompany'])->name('companies.website-analyses');
Route::post('companies/{company}/website-analyses', [WebsiteAnalysisController::class, 'store'])->middleware('throttle:expensive-actions')->name('companies.website-analyses.store');
Route::get('companies/{company}/findings', [WebsiteAnalysisController::class, 'findings'])->name('companies.findings');
Route::post('companies/{company}/people/discover', [PeopleDiscoveryController::class, 'store'])->middleware('throttle:expensive-actions')->name('companies.people.discover');
