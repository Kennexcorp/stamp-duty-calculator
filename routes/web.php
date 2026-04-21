<?php

use App\Http\Controllers\StampDutyController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StampDutyController::class, 'index'])->name('home');
Route::post('/calculate', [StampDutyController::class, 'calculate'])->name('calculate');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
