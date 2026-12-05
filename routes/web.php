<?php

use App\Http\Controllers\MinerController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Login, registration, logout and 2FA routes are registered by Laravel Fortify.

Route::redirect('/', '/miners');

Route::middleware('auth')->group(function () {
    Route::get('/miners', [MinerController::class, 'index'])->name('miners.index');
    Route::get('/miners/create', [MinerController::class, 'create'])->name('miners.create');
    Route::post('/miners', [MinerController::class, 'store'])
        ->middleware('throttle:miner-create')
        ->name('miners.store');

    Route::get('/miners/{miner}/pool', [MinerController::class, 'editPool'])->name('miners.pool.edit');
    Route::put('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-updates')
        ->name('miners.pool.update');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/profile/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])
        ->middleware('throttle:avatar-uploads')
        ->name('profile.avatar.update');
});
