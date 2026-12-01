<?php

use App\Modules\Compliance\Presentation\Http\Controllers\ComplianceController;
use App\Modules\Compliance\Presentation\Http\Controllers\ContactabilityRuleController;
use Illuminate\Support\Facades\Route;

Route::post('compliance/check', [ComplianceController::class, 'check'])->name('compliance.check');
// Contactability matrix (country × channel × recipient type × source).
Route::get('compliance/rules', [ContactabilityRuleController::class, 'index'])->name('compliance.rules.index');
Route::post('compliance/rules', [ContactabilityRuleController::class, 'store'])->name('compliance.rules.store');
Route::put('compliance/rules/{rule}', [ContactabilityRuleController::class, 'update'])->name('compliance.rules.update');
Route::post('compliance/rules/{rule}/review', [ContactabilityRuleController::class, 'review'])->name('compliance.rules.review');
Route::post('compliance/rules/{rule}/retire', [ContactabilityRuleController::class, 'retire'])->name('compliance.rules.retire');
Route::get('compliance/{kind}', [ComplianceController::class, 'records'])->whereIn('kind', ['consents', 'reviews', 'suppressions', 'opt-outs'])->name('compliance.records');
Route::post('compliance/consents', [ComplianceController::class, 'storeConsent'])->name('compliance.consents.store');
Route::post('compliance/consents/{consent}/revoke', [ComplianceController::class, 'revokeConsent'])->name('compliance.consents.revoke');
Route::post('compliance/reviews', [ComplianceController::class, 'storeReview'])->name('compliance.reviews.store');
Route::post('compliance/suppressions', [ComplianceController::class, 'storeSuppression'])->name('compliance.suppressions.store');
Route::post('compliance/suppressions/{entry}/lift', [ComplianceController::class, 'liftSuppression'])->name('compliance.suppressions.lift');
Route::post('compliance/opt-outs', [ComplianceController::class, 'storeOptOut'])->name('compliance.opt-outs.store');
