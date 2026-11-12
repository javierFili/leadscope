<?php

use App\Modules\AIAnalysis\Presentation\Http\Controllers\AiAnalysisController;
use Illuminate\Support\Facades\Route;

Route::get('companies/{company}/ai-analyses', [AiAnalysisController::class, 'forCompany'])->name('companies.ai-analyses');
Route::post('companies/{company}/ai-analyses', [AiAnalysisController::class, 'store'])->middleware('throttle:expensive-actions')->name('companies.ai-analyses.store');
Route::post('companies/{company}/ai-analyses/full', [AiAnalysisController::class, 'full'])->middleware('throttle:expensive-actions')->name('companies.ai-analyses.full');
Route::get('ai-analyses/{aiAnalysis}', [AiAnalysisController::class, 'show'])->name('ai-analyses.show');
Route::get('ai/prompt-versions', [AiAnalysisController::class, 'promptVersions'])->name('ai.prompt-versions');
