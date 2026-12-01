<?php

use App\Modules\CompanyIntelligence\Presentation\Http\Controllers\CompanyFactController;
use Illuminate\Support\Facades\Route;

Route::get('companies/{company}/facts', [CompanyFactController::class, 'index'])->name('companies.facts.index');
Route::post('companies/{company}/facts', [CompanyFactController::class, 'store'])->name('companies.facts.store');
Route::post('companies/{company}/facts/{fact}/retire', [CompanyFactController::class, 'retire'])->name('companies.facts.retire');
