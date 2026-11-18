<?php

use App\Modules\Leads\Presentation\Http\Controllers\LeadPageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('leads')->name('leads.')->group(function () {
    Route::get('/', [LeadPageController::class, 'index'])->name('index');
    Route::get('/create', [LeadPageController::class, 'create'])->name('create');
    Route::get('/export', [LeadPageController::class, 'export'])->name('export');
    Route::get('/{preset}', [LeadPageController::class, 'index'])->whereIn('preset', ['new', 'pending', 'analyzed', 'emailed', 'favorites'])->name('preset');
    Route::get('/{company}', [LeadPageController::class, 'show'])->whereUuid('company')->name('show');
    Route::get('/{company}/edit', [LeadPageController::class, 'edit'])->whereUuid('company')->name('edit');
});
