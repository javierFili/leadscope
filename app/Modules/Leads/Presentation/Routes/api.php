<?php

use App\Modules\Leads\Presentation\Http\Controllers\Api\CompanyApiController;
use App\Modules\Leads\Presentation\Http\Controllers\Api\CompanyDetailsApiController;
use App\Modules\Leads\Presentation\Http\Controllers\Api\CompanyPeopleApiController;
use Illuminate\Support\Facades\Route;

Route::get('companies', [CompanyApiController::class, 'index'])->name('companies.index');
Route::post('companies', [CompanyApiController::class, 'store'])->name('companies.store');
Route::post('companies/duplicate-check', [CompanyApiController::class, 'duplicateCheck'])->name('companies.duplicate-check');
Route::post('companies/bulk', [CompanyApiController::class, 'bulk'])->name('companies.bulk');
Route::get('companies/{company}', [CompanyApiController::class, 'show'])->name('companies.show');
Route::patch('companies/{company}', [CompanyApiController::class, 'update'])->name('companies.update');
Route::delete('companies/{company}', [CompanyApiController::class, 'destroy'])->name('companies.destroy');
Route::post('companies/{company}/favorite', [CompanyApiController::class, 'favorite'])->name('companies.favorite');
Route::patch('companies/{company}/status', [CompanyApiController::class, 'status'])->name('companies.status');
Route::get('companies/{company}/notes', [CompanyDetailsApiController::class, 'notes'])->name('companies.notes');
Route::post('companies/{company}/notes', [CompanyDetailsApiController::class, 'storeNote'])->name('companies.notes.store');
Route::post('companies/{company}/contacts', [CompanyDetailsApiController::class, 'storeContact'])->name('companies.contacts.store');
Route::patch('companies/{company}/contacts/{contact}/verify', [CompanyDetailsApiController::class, 'verifyContact'])->name('companies.contacts.verify');
Route::delete('companies/{company}/contacts/{contact}', [CompanyDetailsApiController::class, 'destroyContact'])->name('companies.contacts.destroy');
Route::get('companies/{company}/processes', [CompanyDetailsApiController::class, 'processes'])->name('companies.processes');
Route::get('companies/{company}/history', [CompanyDetailsApiController::class, 'history'])->name('companies.history');
Route::get('companies/{company}/people', [CompanyPeopleApiController::class, 'index'])->name('companies.people.index');
Route::post('companies/{company}/people', [CompanyPeopleApiController::class, 'store'])->name('companies.people.store');
Route::patch('companies/{company}/people/{person}', [CompanyPeopleApiController::class, 'update'])->name('companies.people.update');
Route::delete('companies/{company}/people/{person}', [CompanyPeopleApiController::class, 'destroy'])->name('companies.people.destroy');
Route::post('companies/{company}/people/{person}/channels', [CompanyPeopleApiController::class, 'storeChannel'])->name('companies.people.channels.store');
