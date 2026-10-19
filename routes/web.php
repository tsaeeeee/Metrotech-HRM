<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WorksiteController;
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

    Route::middleware('role:hr_admin,executive')->group(function (): void {
        Route::get('/management/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::get('/management/positions', [PositionController::class, 'index'])->name('positions.index');
        Route::get('/management/worksites', [WorksiteController::class, 'index'])->name('worksites.index');
        Route::get('/management/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/management/teams', [TeamController::class, 'index'])->name('teams.index');
    });

    Route::middleware('role:hr_admin')->group(function (): void {
        Route::get('/management/departments/create', [DepartmentController::class, 'create'])->name('departments.create');
        Route::post('/management/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::get('/management/departments/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
        Route::patch('/management/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');

        Route::get('/management/positions/create', [PositionController::class, 'create'])->name('positions.create');
        Route::post('/management/positions', [PositionController::class, 'store'])->name('positions.store');
        Route::get('/management/positions/{position}/edit', [PositionController::class, 'edit'])->name('positions.edit');
        Route::patch('/management/positions/{position}', [PositionController::class, 'update'])->name('positions.update');

        Route::get('/management/worksites/create', [WorksiteController::class, 'create'])->name('worksites.create');
        Route::post('/management/worksites', [WorksiteController::class, 'store'])->name('worksites.store');
        Route::get('/management/worksites/{worksite}/edit', [WorksiteController::class, 'edit'])->name('worksites.edit');
        Route::patch('/management/worksites/{worksite}', [WorksiteController::class, 'update'])->name('worksites.update');

        Route::get('/management/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('/management/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/management/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::patch('/management/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');

        Route::get('/management/teams/create', [TeamController::class, 'create'])->name('teams.create');
        Route::post('/management/teams', [TeamController::class, 'store'])->name('teams.store');
        Route::get('/management/teams/{team}/edit', [TeamController::class, 'edit'])->name('teams.edit');
        Route::patch('/management/teams/{team}', [TeamController::class, 'update'])->name('teams.update');
    });
});
