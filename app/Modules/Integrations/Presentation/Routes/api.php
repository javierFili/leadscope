<?php

use App\Modules\Integrations\Presentation\Http\Controllers\IntegrationController;
use Illuminate\Support\Facades\Route;

Route::post('integrations/{provider}/test', [IntegrationController::class, 'test'])->middleware('throttle:expensive-actions')->name('integrations.test');
Route::put('integrations/budgets/{scope}', [IntegrationController::class, 'saveBudget'])->name('integrations.budgets.save');
