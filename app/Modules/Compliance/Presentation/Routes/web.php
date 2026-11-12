<?php

use App\Modules\Compliance\Presentation\Http\Controllers\ComplianceController;
use App\Modules\Compliance\Presentation\Http\Controllers\UnsubscribeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/compliance', [ComplianceController::class, 'page'])->name('compliance.index');

// Public signed opt-out (link included in every outreach email)
Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/unsubscribe', [UnsubscribeController::class, 'show'])->name('compliance.unsubscribe');
    Route::post('/unsubscribe', [UnsubscribeController::class, 'store'])->name('compliance.unsubscribe.store');
});
