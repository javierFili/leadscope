<?php

use App\Modules\Integrations\Presentation\Http\Controllers\IntegrationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
});
