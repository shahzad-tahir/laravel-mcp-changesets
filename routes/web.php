<?php

use App\Http\Controllers\ChangesetController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/changesets');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/changesets', [ChangesetController::class, 'index'])->name('changesets.index');
    Route::get('/changesets/{changeset}', [ChangesetController::class, 'show'])->name('changesets.show');
    Route::post('/changesets/{id}/approve', [ChangesetController::class, 'approve'])->name('changesets.approve');
    Route::post('/changesets/{id}/reject', [ChangesetController::class, 'reject'])->name('changesets.reject');
    Route::post('/changesets/{id}/revert', [ChangesetController::class, 'revert'])->name('changesets.revert');
});
