<?php

use App\Modules\CommercialOpportunity\Presentation\Http\Controllers\CatalogController;
use App\Modules\CommercialOpportunity\Presentation\Http\Controllers\OpportunityController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/opportunities', [OpportunityController::class, 'page'])->name('opportunities.index');
    Route::get('/opportunities/catalog', [CatalogController::class, 'page'])->name('opportunities.catalog');
});
