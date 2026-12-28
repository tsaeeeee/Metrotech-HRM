<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\FacePilotController;
use App\Http\Controllers\AccessController;
use App\Http\Controllers\ActivationController;
use App\Http\Controllers\MyScheduleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardNoteController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\ShiftTemplateController;
use App\Http\Controllers\ShiftAssignmentController;
use App\Http\Controllers\RosterPlannerController;
use App\Http\Controllers\WorksiteController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
});

// Activation must remain reachable while HR is signed in; guest middleware would silently redirect.
Route::get('/activate/{token}', [ActivationController::class, 'show'])->name('access.activate.show');
Route::post('/activate/{token}', [ActivationController::class, 'activate'])
    ->middleware('throttle:5,1')->name('access.activate.submit');
Route::post('/activate/{token}/switch', [ActivationController::class, 'switchAccount'])
    ->middleware(['auth','throttle:5,1'])->name('access.activate.switch');

Route::get('/auth/google', [\App\Http\Controllers\GoogleCalendarController::class,'connect'])->middleware('throttle:10,1')->name('google.connect');
Route::get('/auth/google/callback', [\App\Http\Controllers\GoogleCalendarController::class,'callback'])->middleware('throttle:20,1')->name('google.callback');
Route::get('/reset-password/{token}', [\App\Http\Controllers\PasswordResetController::class,'show'])->middleware('throttle:20,1')->name('password.reset');
Route::post('/reset-password', [\App\Http\Controllers\PasswordResetController::class,'reset'])->middleware('throttle:5,1')->name('password.update');

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'active.account'])->group(function (): void {
    Route::get('/calendar/panel', [\App\Http\Controllers\CalendarController::class,'panel'])->name('calendar.panel');
    Route::get('/calendar', [\App\Http\Controllers\CalendarController::class,'index'])->name('calendar.index');
    Route::patch('/calendar/birthday', [\App\Http\Controllers\CalendarController::class,'birthday'])->name('calendar.birthday');
    Route::post('/calendar/notes', [\App\Http\Controllers\CalendarController::class,'save'])->middleware('throttle:30,1')->name('calendar.notes.store');
    Route::patch('/calendar/notes/{note}', [\App\Http\Controllers\CalendarController::class,'save'])->middleware('throttle:30,1')->name('calendar.notes.update');
    Route::delete('/calendar/notes/{note}', [\App\Http\Controllers\CalendarController::class,'destroy'])->name('calendar.notes.destroy');
    Route::post('/calendar/notes/{id}/resolve', [\App\Http\Controllers\CalendarController::class,'resolve'])->name('calendar.notes.resolve');
    Route::post('/calendar/sync', [\App\Http\Controllers\CalendarController::class,'sync'])->middleware('throttle:3,1')->name('calendar.sync');
    Route::post('/calendar/preferences', [\App\Http\Controllers\GoogleCalendarController::class,'preferences'])->middleware('throttle:10,1')->name('calendar.preferences');
    Route::post('/calendar/disconnect', [\App\Http\Controllers\GoogleCalendarController::class,'disconnect'])->name('calendar.disconnect');
    Route::get('/user-access/passwords', [\App\Http\Controllers\PasswordResetController::class,'index'])->middleware('role:hr_admin')->name('access.passwords');
    Route::post('/user-access/passwords/{user}', [\App\Http\Controllers\PasswordResetController::class,'issue'])->middleware(['role:hr_admin','throttle:10,1'])->name('access.passwords.issue');

    Route::middleware([\App\Http\Middleware\PrivatePayroll::class, 'role:hr_admin,executive,employee,team_lead'])->prefix('payroll')->name('payroll.')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\PayrollController::class, 'index'])->name('index');
        Route::get('/email-batch', [\App\Http\Controllers\PayrollController::class, 'emailPreview'])->middleware('role:hr_admin')->name('email.preview');
        Route::post('/email-batch', [\App\Http\Controllers\PayrollController::class, 'emailBatch'])->middleware(['role:hr_admin','throttle:5,1'])->name('email.batch');
        Route::get('/create', [\App\Http\Controllers\PayrollController::class, 'create'])->middleware('role:hr_admin')->name('create');
        Route::post('/', [\App\Http\Controllers\PayrollController::class, 'store'])->middleware('role:hr_admin')->name('store');
        Route::get('/{payroll}', [\App\Http\Controllers\PayrollController::class, 'show'])->name('show');
        Route::get('/{payroll}/pdf', [\App\Http\Controllers\PayrollController::class, 'download'])->middleware('throttle:20,1')->name('download');
        Route::get('/{payroll}/edit', [\App\Http\Controllers\PayrollController::class, 'edit'])->middleware('role:hr_admin')->name('edit');
        Route::patch('/{payroll}', [\App\Http\Controllers\PayrollController::class, 'update'])->middleware('role:hr_admin')->name('update');
        Route::post('/{payroll}/transition', [\App\Http\Controllers\PayrollController::class, 'transition'])->name('transition');
        Route::post('/{payroll}/email', [\App\Http\Controllers\PayrollController::class, 'email'])->middleware(['role:hr_admin','throttle:5,1'])->name('email');
        Route::post('/{payroll}/email/confirm', [\App\Http\Controllers\PayrollController::class, 'confirmEmail'])->middleware('role:hr_admin')->name('email.confirm');
    });

    Route::middleware('role:employee,team_lead,hr_admin,executive')->group(function (): void {
        Route::get('/reports/monthly-operations', \App\Http\Controllers\PolicyReportController::class)->middleware('role:hr_admin,executive')->name('reports.policy');
        Route::get('/attendance-requests', [\App\Http\Controllers\AttendanceCaseController::class,'index'])->name('attendance.cases');
        Route::post('/attendance-requests', [\App\Http\Controllers\AttendanceCaseController::class,'store'])->name('attendance.cases.store');
        Route::get('/attendance-requests/{case}/document', [\App\Http\Controllers\AttendanceCaseController::class,'document'])->name('attendance.cases.document');
        Route::post('/attendance-requests/{case}/decision', [\App\Http\Controllers\AttendanceCaseController::class,'decide'])->name('attendance.cases.decide');
        Route::post('/attendance-requests/{case}/activities/{activity}/verify',[\App\Http\Controllers\AttendanceCaseController::class,'verifyActivity'])->name('attendance.cases.verify');
        Route::post('/attendance-requests/{case}/activity', [\App\Http\Controllers\AttendanceCaseController::class,'activity'])->name('attendance.cases.activity');
        Route::get('/approvals', [\App\Http\Controllers\ApprovalController::class, 'index'])->middleware('role:hr_admin,team_lead,executive')->name('approvals.index');
        Route::get('/my/tasks', [\App\Http\Controllers\ApprovalController::class, 'index'])->middleware('role:employee')->name('tasks.index');
        Route::get('/leave', [\App\Http\Controllers\LeaveController::class, 'index'])->name('leave.index');
        Route::post('/leave', [\App\Http\Controllers\LeaveController::class, 'store'])->name('leave.store');
        Route::get('/leave-allowances/lookup', [\App\Http\Controllers\LeaveController::class, 'allowanceLookup'])->middleware('role:hr_admin')->name('leave.allowance.lookup');
        Route::get('/leave-preview', [\App\Http\Controllers\LeaveController::class, 'preview'])->name('leave.preview');
        Route::post('/leave-allowances', [\App\Http\Controllers\LeaveController::class, 'allowance'])->middleware('role:hr_admin')->name('leave.allowance');
        Route::get('/leave/{leave}/document',[\App\Http\Controllers\LeaveController::class,'document'])->name('leave.document');
        Route::post('/leave/{leave}/cancellation',[\App\Http\Controllers\LeaveController::class,'requestCancellation'])->name('leave.cancellation');
        Route::post('/leave/{leave}/backup', [\App\Http\Controllers\LeaveController::class,'backup'])->middleware('role:hr_admin')->name('leave.backup');
        Route::get('/leave/{leave}', [\App\Http\Controllers\LeaveController::class, 'show'])->name('leave.show');
        Route::post('/leave/{leave}', [\App\Http\Controllers\LeaveController::class, 'transition'])->name('leave.transition');
    });

    Route::get('/my/profile', [MyScheduleController::class, 'profile'])
        ->middleware('role:employee,team_lead')->name('my.profile');
    Route::get('/my/schedule', [MyScheduleController::class, 'mine'])
        ->middleware('role:employee,team_lead')->name('my.schedule');
    Route::get('/team/schedule', [MyScheduleController::class, 'team'])
        ->middleware('role:team_lead')->name('team.schedule');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/my/face/challenge', [FacePilotController::class, 'challenge'])
        ->middleware(['role:employee,team_lead','throttle:8,1,face-challenge-'])->name('face.challenge');
    Route::post('/my/face/enroll', [FacePilotController::class, 'enroll'])
        ->middleware(['role:employee,team_lead','throttle:5,1,face-enroll-'])->name('face.enroll');
    Route::post('/my/face/trial', [FacePilotController::class, 'trial'])
        ->middleware(['role:employee,team_lead','throttle:5,1,face-trial-'])->name('face.trial');
    Route::post('/management/employees/{employee}/face', [FacePilotController::class, 'manage'])
        ->middleware(['role:hr_admin','throttle:10,1,face-manage-'])->name('face.manage');
    Route::get('/my/attendance', [AttendanceController::class, 'index'])
        ->middleware('role:employee,team_lead')->name('attendance.index');
    Route::get('/my/attendance/capture/{shiftAssignment}', [AttendanceController::class, 'capture'])
        ->middleware('role:employee,team_lead')->name('attendance.capture');
    Route::post('/my/attendance/punch', [AttendanceController::class, 'punch'])
        ->middleware(['role:employee,team_lead','throttle:8,1'])->name('attendance.punch');
    Route::get('/attendance/evidence/{punch}', [AttendanceController::class, 'evidence'])
        ->name('attendance.evidence');
    Route::get('/attendance/records', [AttendanceController::class, 'review'])
        ->middleware('role:hr_admin,executive,team_lead')->name('attendance.review');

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
        Route::get('/management/divisions', [DivisionController::class, 'index'])->name('divisions.index');
        Route::get('/management/positions', [PositionController::class, 'index'])->name('positions.index');
        Route::get('/management/worksites', [WorksiteController::class, 'index'])->name('worksites.index');
        Route::get('/management/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/management/teams', [TeamController::class, 'index'])->name('teams.index');
        Route::get('/scheduling/shift-templates', [ShiftTemplateController::class, 'index'])->name('shift-templates.index');
        Route::get('/scheduling/roster', [ShiftAssignmentController::class, 'index'])->name('shift-assignments.index');
        Route::get('/scheduling/planner', [RosterPlannerController::class, 'index'])->name('roster-planner.index');
    });

    Route::post('/hr/dashboard/notes', [DashboardNoteController::class, 'save'])
        ->middleware(['role:hr_admin','throttle:30,1'])->name('dashboard.notes.save');

    Route::middleware('role:hr_admin')->group(function (): void {
        Route::get('/management/access', [AccessController::class, 'index'])->name('access.index');
        Route::get('/management/access/{employee}', [AccessController::class, 'edit'])->name('access.edit');
        Route::post('/management/access/{employee}', [AccessController::class, 'provision'])->name('access.provision');
        Route::patch('/management/access/{employee}', [AccessController::class, 'update'])->name('access.update');
        Route::post('/management/access/{employee}/renew', [AccessController::class, 'renew'])->middleware('throttle:10,1')->name('access.renew');
        Route::get('/management/departments/create', [DepartmentController::class, 'create'])->name('departments.create');
        Route::post('/management/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::get('/management/departments/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
        Route::patch('/management/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');

        Route::delete('/management/departments/{department}', [DepartmentController::class,'destroy'])->name('departments.destroy');
        Route::delete('/management/positions/{position}', [PositionController::class,'destroy'])->name('positions.destroy');
        Route::resource('/management/divisions', DivisionController::class)->except(['index','show']);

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

        Route::get('/scheduling/shift-templates/create', [ShiftTemplateController::class, 'create'])->name('shift-templates.create');
        Route::post('/scheduling/shift-templates', [ShiftTemplateController::class, 'store'])->name('shift-templates.store');
        Route::get('/scheduling/shift-templates/{shiftTemplate}/edit', [ShiftTemplateController::class, 'edit'])->name('shift-templates.edit');
        Route::delete('/scheduling/shift-templates/{shiftTemplate}', [ShiftTemplateController::class, 'destroy'])->name('shift-templates.destroy');
        Route::post('/scheduling/planner/sync/{employee}', [RosterPlannerController::class, 'sync'])->name('roster-planner.sync');
        Route::patch('/scheduling/shift-templates/{shiftTemplate}', [ShiftTemplateController::class, 'update'])->name('shift-templates.update');

        Route::post('/scheduling/planner/cells', [RosterPlannerController::class, 'saveCells'])
            ->middleware('throttle:45,1')->name('roster-planner.cells');
        Route::post('/scheduling/planner/day', [RosterPlannerController::class, 'save'])
            ->middleware('throttle:120,1')->name('roster-planner.save');
        Route::post('/scheduling/planner/range', [RosterPlannerController::class, 'fillRange'])
            ->middleware('throttle:30,1')->name('roster-planner.range');
        Route::get('/scheduling/roster/create', [ShiftAssignmentController::class, 'create'])->name('shift-assignments.create');
        Route::post('/scheduling/roster', [ShiftAssignmentController::class, 'store'])->name('shift-assignments.store');
        Route::get('/scheduling/roster/{shiftAssignment}/edit', [ShiftAssignmentController::class, 'edit'])->name('shift-assignments.edit');
        Route::patch('/scheduling/roster/{shiftAssignment}', [ShiftAssignmentController::class, 'update'])->name('shift-assignments.update');
        Route::get('/scheduling/roster/{shiftAssignment}/cancel', [ShiftAssignmentController::class, 'confirmCancel'])->name('shift-assignments.confirm-cancel');
        Route::post('/scheduling/roster/{shiftAssignment}/cancel', [ShiftAssignmentController::class, 'cancel'])->name('shift-assignments.cancel');

        Route::get('/management/teams/create', [TeamController::class, 'create'])->name('teams.create');
        Route::post('/management/teams', [TeamController::class, 'store'])->name('teams.store');
        Route::get('/management/teams/{team}/edit', [TeamController::class, 'edit'])->name('teams.edit');
        Route::patch('/management/teams/{team}', [TeamController::class, 'update'])->name('teams.update');
    });
});

