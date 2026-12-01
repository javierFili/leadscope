<?php

use App\Modules\Crm\Presentation\Http\Controllers\CrmActivityController;
use App\Modules\Crm\Presentation\Http\Controllers\DealController;
use App\Modules\Crm\Presentation\Http\Controllers\MeetingController;
use App\Modules\Crm\Presentation\Http\Controllers\ProposalController;
use Illuminate\Support\Facades\Route;

Route::get('deals', [DealController::class, 'index'])->name('deals.index');
Route::post('deals', [DealController::class, 'store'])->name('deals.store');
Route::get('deals/{deal}', [DealController::class, 'show'])->name('deals.show');
Route::patch('deals/{deal}', [DealController::class, 'update'])->name('deals.update');
Route::delete('deals/{deal}', [DealController::class, 'destroy'])->name('deals.destroy');
Route::post('deals/{deal}/stage', [DealController::class, 'stage'])->name('deals.stage');
Route::post('deals/{deal}/suggestion/accept', [DealController::class, 'acceptSuggestion'])->name('deals.suggestion.accept');
Route::post('deals/{deal}/suggestion/dismiss', [DealController::class, 'dismissSuggestion'])->name('deals.suggestion.dismiss');
Route::post('deals/{deal}/meetings', [MeetingController::class, 'store'])->name('deals.meetings.store');
Route::patch('meetings/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
Route::post('deals/{deal}/proposals', [ProposalController::class, 'store'])->name('deals.proposals.store');
Route::patch('proposals/{proposal}', [ProposalController::class, 'update'])->name('proposals.update');
Route::post('proposals/{proposal}/status', [ProposalController::class, 'status'])->name('proposals.status');
Route::get('proposals/{proposal}/pdf', [ProposalController::class, 'pdf'])->name('proposals.pdf');
Route::get('companies/{company}/crm', [DealController::class, 'company'])->name('companies.crm');
Route::get('crm/activities/pending', [CrmActivityController::class, 'pending'])->name('crm.activities.pending');
Route::post('crm/activities', [CrmActivityController::class, 'store'])->name('crm.activities.store');
Route::post('crm/activities/{activity}/complete', [CrmActivityController::class, 'complete'])->name('crm.activities.complete');
