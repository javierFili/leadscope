<?php

use App\Modules\Assessments\Presentation\Http\Controllers\AssessmentController;
use Illuminate\Support\Facades\Route;

Route::get('companies/{company}/assessments', [AssessmentController::class, 'index'])->name('companies.assessments');
Route::get('companies/{company}/assessments/{type}/latest', [AssessmentController::class, 'latest'])->whereAlpha('type')->name('companies.assessments.latest');
Route::post('companies/{company}/assessments', [AssessmentController::class, 'store'])->middleware('throttle:expensive-actions')->name('companies.assessments.store');
Route::get('assessments/{assessment}', [AssessmentController::class, 'show'])->name('assessments.show');
Route::post('assessments/{assessment}/cancel', [AssessmentController::class, 'cancel'])->name('assessments.cancel');
Route::post('assessments/{assessment}/retry', [AssessmentController::class, 'retry'])->middleware('throttle:expensive-actions')->name('assessments.retry');
Route::get('assessments/{fromAssessment}/compare/{toAssessment}', [AssessmentController::class, 'compare'])->name('assessments.compare');
Route::get('assessment-findings/{finding}', [AssessmentController::class, 'finding'])->whereNumber('finding')->name('assessment-findings.show');
