<?php

use App\Modules\Scoring\Presentation\Http\Controllers\ScoringController;
use Illuminate\Support\Facades\Route;

Route::get('companies/{company}/scores', [ScoringController::class, 'forCompany'])->name('companies.scores');
Route::post('companies/{company}/scores/recalculate', [ScoringController::class, 'recalculate'])->name('companies.scores.recalculate');
Route::get('scoring/profiles', [ScoringController::class, 'profiles'])->name('scoring.profiles');
Route::put('scoring/profiles/{type}', [ScoringController::class, 'updateProfile'])->name('scoring.profiles.update');
