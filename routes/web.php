<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/executive', [DashboardController::class, 'executive'])
        ->middleware('role:executive')->name('dashboard.executive');

    Route::get('/hr', [DashboardController::class, 'hr'])
        ->middleware('role:hr_admin')->name('dashboard.hr');

    Route::get('/team', [DashboardController::class, 'team'])
        ->middleware('role:team_lead')->name('dashboard.team');

    Route::get('/employee', [DashboardController::class, 'employee'])
        ->middleware('role:employee')->name('dashboard.employee');
});
