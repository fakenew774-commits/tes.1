<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\OperatorController;
use App\Http\Controllers\SupervisorController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('operator.index')
        : redirect()->route('login');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/dashboard', fn () => redirect()->route('operator.index'));

Route::middleware('auth')->group(function () {
    // Semua peran melihat layar operator
    Route::get('/operator', [OperatorController::class, 'index'])->name('operator.index');
    Route::get('/operator/status', [OperatorController::class, 'status'])->name('operator.status');
    Route::get('/operator/history', [OperatorController::class, 'history'])->name('operator.history');

    // Kendali beban: operator dan supervisor
    Route::middleware('role:operator,supervisor')->group(function () {
        Route::post('/operator/devices/{device}/command', [OperatorController::class, 'command'])->name('operator.command');
        Route::post('/operator/mitigation/{mitigation}/cancel', [OperatorController::class, 'cancelMitigation'])->name('operator.cancel');
    });

    // Reset proteksi: teknisi dan supervisor
    Route::post('/operator/protection/reset', [OperatorController::class, 'resetProtection'])
        ->middleware('role:teknisi,supervisor')
        ->name('operator.reset');

    // Pengaturan: supervisor saja
    Route::middleware('role:supervisor')->prefix('supervisor')->name('supervisor.')->group(function () {
        Route::get('/', [SupervisorController::class, 'index'])->name('index');
        Route::post('/settings', [SupervisorController::class, 'saveSettings'])->name('settings');
        Route::post('/devices/{device}/priority', [SupervisorController::class, 'setPriority'])->name('priority');
    });
});
