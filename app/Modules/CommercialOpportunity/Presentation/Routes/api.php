<?php

use App\Modules\CommercialOpportunity\Presentation\Http\Controllers\CatalogController;
use App\Modules\CommercialOpportunity\Presentation\Http\Controllers\LeadScoreController;
use App\Modules\CommercialOpportunity\Presentation\Http\Controllers\OpportunityController;
use Illuminate\Support\Facades\Route;

Route::get('opportunities', [OpportunityController::class, 'index'])->name('opportunities.index');
Route::get('opportunity-analyses/{opportunityAnalysis}', [OpportunityController::class, 'show'])->name('opportunity-analyses.show');
Route::get('companies/{company}/opportunities', [OpportunityController::class, 'forCompany'])->name('companies.opportunities');
Route::post('companies/{company}/opportunities', [OpportunityController::class, 'store'])->middleware('throttle:expensive-actions')->name('companies.opportunities.store');
Route::post('companies/{company}/opportunities/ai-summary', [OpportunityController::class, 'aiSummary'])->middleware('throttle:expensive-actions')->name('companies.opportunities.ai-summary');
Route::post('companies/{company}/analyses/run-all', [OpportunityController::class, 'runAll'])->middleware('throttle:expensive-actions')->name('companies.analyses.run-all');

Route::get('opportunity-catalog', [CatalogController::class, 'index'])->name('opportunity-catalog.index');
Route::post('opportunity-catalog/services', [CatalogController::class, 'storeService'])->name('opportunity-catalog.services.store');
Route::patch('opportunity-catalog/services/{service}', [CatalogController::class, 'updateService'])->name('opportunity-catalog.services.update');
Route::post('opportunity-catalog/signals', [CatalogController::class, 'storeSignal'])->name('opportunity-catalog.signals.store');
Route::patch('opportunity-catalog/signals/{signal}', [CatalogController::class, 'updateSignal'])->name('opportunity-catalog.signals.update');
Route::get('companies/{company}/lead-score', [LeadScoreController::class, 'show'])->name('companies.lead-score');
Route::post('companies/{company}/lead-score', [LeadScoreController::class, 'recalculate'])->name('companies.lead-score.recalculate');
